<?php

namespace App\Http\Controllers\Submissions;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

use App\Jobs\JudgeSubmission;
use App\Jobs\WriteSubmissionHint;

use App\Models\Submission;
use App\Models\Problem;

//use App\Http\Controllers\Problems\ProblemController;

class SubmissionController extends Controller
{
    // List all submissions
    public function index(Request $request)
    {
        $submissions = Submission::query();

        $user = Auth::user();
        $mineOnly = $request->boolean('my_submissions_only');

        if ($mineOnly && isset($user)) {
            $user_handle = $user->user_handle;
            $submissions->whereHas('owner', function ($query) use ($user_handle) {
                $query->where('user_handle',  $user_handle);
            });
        }

        if ($request->has('user_handle') && $request->user_handle != '') {
            $user_handle = $request->user_handle;
            $submissions->whereHas('owner', function ($query) use ($user_handle) {
                $query->where('user_handle',  $user_handle);
            });
        }

        if ($request->has('problem_title') && $request->problem_title != '') {
            $submissions->whereHas('problem', function ($query) use ($request) {
                $query->where('title', 'like', '%' . $request->problem_title . '%');
            });
        }

        if ($request->has('result') && $request->result != '') {
            $submissions->where('result', $request->result)->where('status', 'done');
        }

        if ($request->has('language') && $request->language != '') {
            $submissions->where('language', $request->language);
        }

        // Only the columns the list shows: code and emails stay out of the page
        $submissions = $submissions
            ->select(['id', 'language', 'status', 'result', 'original_link', 'owner_id', 'problem_id', 'created_at'])
            ->with(['problem:id,problem_handle,title,website', 'owner:user_handle,name'])
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('submissions/Index', [
            'submissions' => $submissions,
            'filters' => [
                'problem_title' => $request->get('problem_title', ''),
                'user_handle' => $request->get('user_handle', ''),
                'result' => $request->get('result', ''),
                'language' => $request->get('language', ''),
                'my_submissions_only' => $request->boolean('my_submissions_only'),
            ],
        ]);
    }

    public function index_by_problem($problem_handle)
    {

        $submissions = Submission::query();
        if (isset($problem_handle)) {
            $submissions->whereHas('problem', function ($query) use ($problem_handle) {
                $query->where('problem_handle',  $problem_handle);
            });
        }

        $user = Auth::user();
        if (isset($user)) {
            $user_handle = $user->user_handle;
            $submissions->whereHas('owner', function ($query) use ($user_handle) {
                $query->where('user_handle',  $user_handle);
            });
        }

        $submissions = $submissions->with('problem')->get();
        return view('submissions.index_by_problem', compact('submissions'));
    }

    public function general_create()
    {
        return Inertia::render('submissions/Create');
    }

    public function create($problem_handle)
    {
        return Inertia::render('submissions/Create', ['problemHandle' => $problem_handle]);
    }

    public function general_store(Request $request)
    {
        $problem_handle = $request->validate(['problem_handle' => 'required|string'])['problem_handle'];

        if (!Problem::where('problem_handle', $problem_handle)->exists()) {
            return back()->withErrors(['problem_handle' => 'Problem does not exist in the database.']);
        }

        return $this->store($request, $problem_handle);
    }

    // Store a new submission; the judge runs it in the background
    public function store(Request $request, $problem_handle)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:65000',
            'language' => 'required|in:python',
        ], ['language.in' => 'Only Python can be judged for now.']);

        $problem = Problem::where('problem_handle', $problem_handle)->firstOrFail();

        if ($problem->sampleTests() === []) {
            return back()->withErrors(['problem_handle' => 'This problem has no sample tests, so it cannot be judged here.']);
        }

        $submission = $problem->submissions()->create($validated + [
            'owner_id' => Auth::user()->user_handle,
            'status' => 'queued',
            'oj_response' => '',
        ]);

        JudgeSubmission::dispatch($submission);

        return redirect()->route('submissions.show', $submission->id);
    }

    // Show a single submission
    public function show($id)
    {
        $submission = Submission::with(['owner:user_handle,name', 'problem'])->findOrFail($id);
        $isOwner = $submission->owner_id === Auth::user()->user_handle;

        return Inertia::render('submissions/Show', [
            'submission' => $submission->only([
                'id', 'status', 'result', 'oj_response', 'judge_results', 'language', 'code', 'original_link', 'created_at',
            ]) + [
                'owner' => $submission->owner->name,
                'hint_status' => $isOwner ? $submission->hint_status : null,
                'hint' => $isOwner ? $submission->ai_response : null,
            ],
            'problem' => $submission->problem->only(['problem_handle', 'title']) + ['samples' => $submission->problem->sampleTests()],
            'isOwner' => $isOwner,
        ]);
    }

    public function generateAiHint($id)
    {
        $submission = Submission::findOrFail($id);
        abort_unless($submission->owner_id === Auth::user()->user_handle, 403);

        // One hint per submission. A worker that died must not block it forever.
        $waiting = in_array($submission->hint_status, ['queued', 'running'], true)
            && $submission->hint_requested_at?->gt(now()->subMinutes(15));

        if ($submission->ai_response || $waiting) {
            return back();
        }

        if (in_array($submission->status, ['queued', 'running'], true)) {
            return back()->withErrors(['hint' => 'Wait for the tests to finish first.']);
        }

        $usedToday = Submission::where('owner_id', $submission->owner_id)
            ->where('hint_requested_at', '>=', now()->startOfDay())
            ->count();

        if ($usedToday >= config('services.arena_ai.hint_daily_limit')) {
            return back()->withErrors(['hint' => 'You have used all your hints for today.']);
        }

        $submission->update(['hint_status' => 'queued', 'hint_requested_at' => now()]);
        WriteSubmissionHint::dispatch($submission);

        return back();
    }
}
