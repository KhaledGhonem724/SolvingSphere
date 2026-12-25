<?php

namespace App\Http\Controllers\Containers;

use App\Http\Controllers\Controller;
use App\Models\Roadmap;
use App\Models\Topic;
use App\Services\RoadmapProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class RoadmapController extends Controller
{
    public function __construct(private RoadmapProgress $progress) {}

    public function index(Request $request)
    {
        $user = $request->user();

        return Inertia::render('Containers/Roadmaps', [
            'roadmaps' => Roadmap::visibleTo($user)->withCount('topics')->recommendedFirst()->orderBy('id')->get(),
            'authHandle' => $user->user_handle,
            // Those that the user started, by id
            'started' => (object) collect($this->progress->mine($user))->mapWithKeys(fn (array $path) => [$path['id'] => $path['percent']])->all(),
        ]);
    }

    public function create()
    {
        return Inertia::render('Containers/CreateRoadmap');
    }

    public function store(Request $request)
    {
        $roadmap = $this->fill($request, new Roadmap(['owner_id' => $request->user()->user_handle]));

        // Its owner goes on by adding stations there
        return to_route('roadmaps.show', $roadmap->id)->with('success', 'Roadmap created successfully.');
    }

    public function update(Request $request, Roadmap $roadmap)
    {
        abort_unless($roadmap->isOwnedBy($request->user()), 403);
        $this->fill($request, $roadmap);

        return to_route('roadmaps.show', $roadmap->id)->with('success', 'Changes saved.');
    }

    public function show(Request $request, $id)
    {
        $roadmap = Roadmap::findOrFail($id);
        abort_unless($roadmap->isVisibleTo($request->user()), 403, 'You do not have permission to view this roadmap.');

        return $this->page($request, $roadmap);
    }

    public function shared(Request $request, $token)
    {
        return $this->page($request, Roadmap::where('share_token', $token)->firstOrFail());
    }

    public function destroy(Request $request, Roadmap $roadmap)
    {
        abort_unless($roadmap->isOwnedBy($request->user()), 403);
        $roadmap->delete();

        return redirect()->route('roadmaps.index')->with('success', 'Roadmap deleted successfully.');
    }

    /** Adds a topic that is there already, or a new one with this name. */
    public function addTopic(Request $request, Roadmap $roadmap): JsonResponse
    {
        $user = $request->user();
        abort_unless($roadmap->isOwnedBy($user), 403);
        $data = $request->validate(['id' => 'required_without:title|integer|exists:topics,id', 'title' => 'required_without:id|string|max:255']);

        DB::transaction(function () use ($data, $user, $roadmap) {
            if (isset($data['id'])) {
                $topic = Topic::findOrFail($data['id']);
                // The page of the roadmap would give the link of a private topic to others
                abort_unless($topic->isVisibleTo($user), 403);
            } else {
                $topic = new Topic(['title' => $data['title'], 'description' => '', 'owner_id' => $user->user_handle]);
                $topic->setVisibility($roadmap->visibility);
                $topic->save();
            }
            $roadmap->addTopic($topic);
        });

        return response()->json(['saved' => true]);
    }

    /** The whole order after a move. */
    public function arrange(Request $request, Roadmap $roadmap): JsonResponse
    {
        abort_unless($roadmap->isOwnedBy($request->user()), 403);
        $data = $request->validate(['topics' => 'required|array|max:'.Roadmap::MAX_TOPICS, 'topics.*' => 'required|integer']);

        return $roadmap->arrange(array_values($data['topics']))
            ? response()->json(['saved' => true])
            : response()->json(['message' => 'The roadmap was changed somewhere else, so this is how it is now. Try again.'], 422);
    }

    public function removeTopic(Request $request, Roadmap $roadmap, $topic): JsonResponse
    {
        abort_unless($roadmap->isOwnedBy($request->user()), 403);
        abort_unless($roadmap->topics()->detach($topic), 404, 'Topic not found in roadmap.');

        return response()->json(['saved' => true]);
    }

    /** Puts the roadmap on the home page of the user, and opens its next step. */
    public function start(Request $request, Roadmap $roadmap)
    {
        $user = $request->user();
        $this->allowWalking($request, $roadmap);
        $roadmap->walkers()->syncWithoutDetaching([$user->user_handle => ['token' => $request->input('token')]]);

        return redirect($this->progress->for($roadmap->newCollection([$roadmap]), $user)[$roadmap->id]['next']['url'] ?? $roadmap->urlFor($user));
    }

    /** Takes it off the home page. What was solved stays. */
    public function leave(Request $request, Roadmap $roadmap)
    {
        $roadmap->walkers()->detach($request->user()->user_handle);

        return back();
    }

    /** The user says that a station is done, or that it is not. */
    public function done(Request $request, Roadmap $roadmap, Topic $topic): JsonResponse
    {
        $this->allowWalking($request, $roadmap);
        abort_unless($roadmap->topics()->whereKey($topic->id)->exists() && $roadmap->shows($topic), 404);
        $key = ['topic_id' => $topic->id, 'user_id' => $request->user()->user_handle];

        $request->validate(['done' => 'required|boolean']);
        $request->boolean('done')
            ? DB::table('finished_topics')->insertOrIgnore($key + ['created_at' => now(), 'updated_at' => now()])
            : DB::table('finished_topics')->where($key)->delete();

        return response()->json(['saved' => true]);
    }

    private function page(Request $request, Roadmap $roadmap)
    {
        $user = $request->user();

        return Inertia::render('Containers/RoadmapShow', [
            'roadmap' => $roadmap->only(['id', 'title', 'description', 'visibility', 'owner_id', 'share_token', 'recommended_at']),
            'path' => fn () => $this->progress->for($roadmap->newCollection([$roadmap]), $user)[$roadmap->id],
            'started' => fn () => $user !== null && $roadmap->walkers()->whereKey($user->user_handle)->exists(),
        ]);
    }

    /** Those who can see it can walk it, also with the link of a private one. */
    private function allowWalking(Request $request, Roadmap $roadmap): void
    {
        $token = $request->validate(['token' => 'nullable|string|max:64'])['token'] ?? null;
        abort_unless($roadmap->isVisibleTo($request->user()) || $roadmap->opensWith($token), 403);
    }

    private function fill(Request $request, Roadmap $roadmap): Roadmap
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'visibility' => 'required|in:public,private',
        ]);
        $roadmap->fill(['title' => $data['title'], 'description' => $data['description'] ?? '']);
        $roadmap->setVisibility($data['visibility']);
        $roadmap->save();

        return $roadmap;
    }
}
