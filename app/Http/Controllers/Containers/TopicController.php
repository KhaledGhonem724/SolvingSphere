<?php

namespace App\Http\Controllers\Containers;

use App\Http\Controllers\Controller;
use App\Models\Topic;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;


class TopicController extends Controller
{
    /** The page lists titles only, so statements are not loaded. */
    private const PROBLEM_COLUMNS = 'problems:id,problem_handle,title';

    public function index()
    {
        $authHandle = auth()->user()->user_handle;
        $topics = Topic::withCount('problems')
            ->where(function ($query) use ($authHandle) {
                $query->where('visibility', 'public')
                    ->orWhere('owner_id', $authHandle);
            })
            ->get();

        return Inertia::render('Containers/Topics', [
            'topics' => $topics,
            'authHandle' => $authHandle,
        ]);
    }

    public function create()
    {
        return Inertia::render('Containers/CreateTopic');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'visibility' => 'required|in:public,private',
        ]);

        $topic = Topic::create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? '',
            'visibility' => $validated['visibility'],
            'owner_id' => auth()->user()->user_handle,
            'share_token' => $validated['visibility'] === 'private' ? Str::random(32) : null,
        ]);

        // Its owner goes on by adding problems there
        return redirect()->route('topics.show', $topic->id)->with('success', 'Topic created successfully.');
    }


    public function show($id)
    {
        $topic = Topic::with(self::PROBLEM_COLUMNS)->findOrFail($id);

        if ($topic->visibility === 'public' || $topic->owner_id === auth()->user()->user_handle) {
            return Inertia::render('Containers/TopicShow', ['topic' => $topic]);
        }

        abort(403, 'You do not have permission to view this topic.');
    }

    public function destroy(Topic $topic)
    {
        if ($topic->owner_id !== auth()->user()->user_handle) {
            abort(403);
        }

        $topic->delete();

        return redirect()->route('topics.index')->with('success', 'Topic deleted successfully.');
    }

    public function post(Request $request, Topic $topic)
    {
        abort_unless($topic->visibility === 'public' || $topic->owner_id === auth()->user()->user_handle, 403);

        return $topic->load('problems');
    }

    public function shared($token)
    {
        $topic = Topic::where('share_token', $token)->with(self::PROBLEM_COLUMNS)->firstOrFail();

        return Inertia::render('Containers/TopicShow', ['topic' => $topic]);
    }
}
