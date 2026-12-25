<?php

namespace App\Http\Controllers\Containers;

use App\Http\Controllers\Controller;
use App\Models\Problem;
use App\Models\Tag;
use App\Models\Topic;
use App\Services\RoadmapProgress;
use App\Support\Like;
use App\Support\Markdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TopicController extends Controller
{
    /** The page lists titles only, so statements are not loaded. */
    private const PROBLEM_COLUMNS = 'problems:id,problem_handle,title,difficulty';

    public function index(Request $request)
    {
        return Inertia::render('Containers/Topics', [
            'topics' => Topic::visibleTo($request->user())->withCount('problems')->recommendedFirst()->orderBy('id')->get(),
            'authHandle' => $request->user()->user_handle,
        ]);
    }

    /** Topics for a roadmap, those of the user first. */
    public function pick(Request $request): JsonResponse
    {
        $term = trim($request->validate(['q' => 'nullable|string|max:200'])['q'] ?? '');

        return response()->json(Topic::visibleTo($request->user())->withCount('problems')
            ->when($term !== '', fn ($query) => Like::any($query, ['title'], $term))
            ->orderByRaw('owner_id = ? desc', [$request->user()->user_handle])->recommendedFirst()->latest('updated_at')->latest('id')
            ->limit(20)->get(['id', 'title', 'visibility', 'owner_id', 'recommended_at']));
    }

    public function create()
    {
        return Inertia::render('Containers/CreateTopic');
    }

    public function store(Request $request)
    {
        $topic = $this->fill($request, new Topic(['owner_id' => $request->user()->user_handle]));

        // Its owner goes on by writing the lesson there
        return redirect()->route('topics.show', $topic->id)->with('success', 'Topic created successfully.');
    }

    public function update(Request $request, Topic $topic)
    {
        abort_unless($topic->isOwnedBy($request->user()), 403);
        $this->fill($request, $topic);

        return to_route('topics.show', $topic->id)->with('success', 'Changes saved.');
    }

    /** The explanation of the topic, in Markdown. */
    public function lesson(Request $request, Topic $topic)
    {
        abort_unless($topic->isOwnedBy($request->user()), 403);
        $topic->update($request->validate(['lesson' => 'nullable|string|max:50000']) + ['lesson' => null]);

        return to_route('topics.show', $topic->id)->with('success', 'Changes saved.');
    }

    /** All its videos and articles, in order. */
    public function resources(Request $request, Topic $topic): JsonResponse
    {
        abort_unless($topic->isOwnedBy($request->user()), 403);
        $data = $request->validate([
            'resources' => 'present|array|max:50',
            'resources.*.type' => ['required', Rule::in(Topic::RESOURCE_TYPES)],
            'resources.*.title' => 'required|string|max:200',
            'resources.*.url' => 'required|string|url:http,https|max:2048',
        ], [
            'resources.max' => 'A topic has at most 50 videos and articles.',
            'resources.*.title.required' => 'Write a name for the link.',
            'resources.*.url.*' => 'Write the full link, starting with https://',
        ]);
        $topic->update(['resources' => array_values($data['resources'])]);

        return response()->json(['saved' => true]);
    }

    /** The whole order after a move, with the level of each problem. */
    public function arrange(Request $request, Topic $topic): JsonResponse
    {
        abort_unless($topic->isOwnedBy($request->user()), 403);
        $data = $request->validate([
            'levels' => ['required', 'array:'.implode(',', Topic::LEVELS)],
            'levels.*' => 'present|array|max:'.Topic::MAX_PROBLEMS,
            'levels.*.*' => 'required|string|max:255',
        ]);

        return $topic->arrange($data['levels'])
            ? response()->json(['saved' => true])
            : response()->json(['message' => 'The topic was changed somewhere else, so this is how it is now. Try again.'], 422);
    }

    public function destroy(Request $request, Topic $topic)
    {
        abort_unless($topic->isOwnedBy($request->user()), 403);
        $topic->delete();

        return redirect()->route('topics.index')->with('success', 'Topic deleted successfully.');
    }

    public function post(Request $request, Topic $topic)
    {
        abort_unless($topic->isVisibleTo($request->user()), 403);

        return $topic->load('problems');
    }

    public function show(Request $request, $id)
    {
        $topic = Topic::findOrFail($id);
        abort_unless($topic->isVisibleTo($request->user()), 403, 'You do not have permission to view this topic.');

        return $this->page($request, $topic);
    }

    public function shared(Request $request, $token)
    {
        return $this->page($request, Topic::where('share_token', $token)->firstOrFail());
    }

    private function page(Request $request, Topic $topic)
    {
        $user = $request->user();
        $mine = $topic->isOwnedBy($user);
        $topic->load(self::PROBLEM_COLUMNS)->makeVisible(['resources', ...($mine ? ['lesson'] : [])]);
        // Asked once, also when only a part of the page is read again
        $subject = null;
        $tag = function () use ($topic, &$subject) {
            return $subject ??= $topic->subject();
        };

        return Inertia::render('Containers/TopicShow', [
            'topic' => $topic,
            'html' => $topic->lesson ? Markdown::html($topic->lesson) : null,
            // By handle: what the visitor solved or tried
            'states' => (object) ($user ? Problem::statesFor($user, $topic->problems) : []),
            'paths' => fn () => $user ? app(RoadmapProgress::class)->through($topic, $user) : [],
            'subject' => fn () => $tag()?->only(['id', 'name']),
            'suggestions' => fn () => $mine && $tag() ? $this->suggestions($topic, $tag()) : [],
            'tags' => fn () => $mine ? Tag::has('problems')->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    /** Other problems with its tag, some of each difficulty, for its owner to add. */
    private function suggestions(Topic $topic, Tag $tag): array
    {
        return collect(Problem::DIFFICULTIES)->flatMap(fn (string $difficulty) => $tag->problems()
            ->whereNotIn('problems.id', $topic->problems->modelKeys())->where('difficulty', $difficulty)
            ->orderByDesc('problems.id')->limit(3)->get(['problems.id', 'problem_handle', 'title', 'website', 'difficulty'])
            ->map->only(['problem_handle', 'title', 'website', 'difficulty']))->all();
    }

    private function fill(Request $request, Topic $topic): Topic
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'visibility' => 'required|in:public,private',
            'tag_id' => 'nullable|integer|exists:tags,id',
        ]);
        $topic->fill(['title' => $data['title'], 'description' => $data['description'] ?? '']);
        if ($request->has('tag_id')) {
            $topic->tag_id = $data['tag_id'] ?? null;
        }
        $topic->setVisibility($data['visibility']);
        $topic->save();

        return $topic;
    }
}
