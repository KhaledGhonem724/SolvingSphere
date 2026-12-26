<?php

namespace App\Http\Controllers\Submissions;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

use App\Jobs\FetchVerdict;
use App\Jobs\JudgeSubmission;
use App\Jobs\RunSamples;
use App\Jobs\WriteSubmissionHint;

use App\Models\GroupEvent;
use App\Models\LinkedAccount;
use App\Models\Submission;
use App\Models\Problem;
use App\Services\Arena\Languages;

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
            ->withoutHidden($user)
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('submissions/Index', [
            'submissions' => $submissions,
            'filters' => [
                'problem_title' => $request->input('problem_title', ''),
                'user_handle' => $request->input('user_handle', ''),
                'result' => $request->input('result', ''),
                'language' => $request->input('language', ''),
                'my_submissions_only' => $request->boolean('my_submissions_only'),
            ],
        ]);
    }

    /** The user's own submissions on one problem: the list page with its filters set. */
    public function index_by_problem($problem_handle)
    {
        $problem = Problem::where('problem_handle', $problem_handle)->firstOrFail(['title']);

        return to_route('submissions.index', ['problem_title' => $problem->title, 'my_submissions_only' => 1]);
    }

    public function general_create()
    {
        return Inertia::render('submissions/Create', ['languages' => Languages::available()]);
    }

    /** The problem page has the editor. */
    public function create(Problem $problem)
    {
        return to_route('problems.show', $problem);
    }

    public function general_store(Request $request)
    {
        $problem_handle = $request->validate(['problem_handle' => 'required|string'])['problem_handle'];

        if (!Problem::where('problem_handle', $problem_handle)->exists()) {
            return back()->withErrors(['problem_handle' => 'Problem does not exist in the database.']);
        }

        $problem = Problem::where('problem_handle', $problem_handle)->firstOrFail();
        if ($problem->type !== 'code' || ! $problem->isOwn()) {
            return back()->withErrors(['problem_handle' => 'Answer this problem on its own page.']);
        }

        $submission = $this->submit($request, $problem);

        return to_route('submissions.show', $submission->id);
    }

    // From the problem page or a contest, which show the result next to the code
    public function store(Request $request, Problem $problem)
    {
        $this->submit($request, $problem);
        $event = GroupEvent::runningWith($problem->id)->find($request->integer('contest'));

        return $event ? redirect("{$event->url()}/problems/{$problem->problem_handle}") : to_route('problems.show', $problem);
    }

    // Store a new submission; the judge runs it in the background
    private function submit(Request $request, Problem $problem): Submission
    {
        if (! $problem->isOwn()) {
            return $this->sendElsewhere($request, $problem);
        }

        $validated = $problem->type === 'choice' ? $this->chosen($request, $problem) : $this->code($request, $problem);

        if (! $problem->canBeJudged()) {
            throw ValidationException::withMessages(['problem_handle' => 'This problem has no sample tests, so it cannot be judged here.']);
        }

        $submission = $problem->submissions()->create($validated + [
            'owner_id' => Auth::user()->user_handle,
            'group_event_id' => GroupEvent::counting(Auth::user(), $problem->id, $request->integer('contest'))?->id,
            'status' => 'queued',
            'oj_response' => '',
        ]);

        // A quiz has nothing to run, so its result is on the next page already
        $problem->isQuiz() ? Bus::dispatchNow(new JudgeSubmission($submission)) : JudgeSubmission::dispatch($submission);

        return $submission;
    }

    /** @return array{code: string, language: string} */
    private function code(Request $request, Problem $problem): array
    {
        return $request->validate([
            'code' => 'required|string|max:65000',
            'language' => ['required', Rule::in($problem->languages())],
        ], ['language.in' => 'This problem cannot be solved in this language.']);
    }

    /** Runs the code on the samples, which is not a try. The page asks for the result with the name it gets here. */
    public function run(Request $request, Problem $problem): JsonResponse
    {
        abort_unless($problem->canBeJudged() && ! $problem->isQuiz(), 422);
        $data = $this->code($request, $problem);
        $run = (string) Str::uuid();
        RunSamples::dispatch($this->runKey($run), $problem, $data['language'], $data['code']);

        return response()->json(['run' => $run]);
    }

    public function ran(Problem $problem, string $run): JsonResponse
    {
        return response()->json(Cache::get($this->runKey($run), ['status' => 'waiting']));
    }

    /** Nobody finds the run of somebody else. */
    private function runKey(string $run): string
    {
        return 'sample-run:'.Auth::user()->user_handle.":{$run}";
    }

    /** The user sends it on the site of the problem. We keep the code and wait for what the judge there says. */
    private function sendElsewhere(Request $request, Problem $problem): Submission
    {
        $data = $request->validate(['code' => 'required|string|max:65000', 'language' => ['required', Rule::in(Languages::available())]]);
        $mine = ['owner_id' => $request->user()->user_handle];

        $account = LinkedAccount::firstWhere(['user_id' => $mine['owner_id'], 'website' => $problem->website]);
        if (! $problem->external || ! $account?->proven()) {
            throw ValidationException::withMessages(['problem_handle' => 'This problem is judged on its own site. Link your account there and its result comes here.']);
        }

        $waiting = fn () => Submission::where($mine)->where('status', 'sent');
        $submission = $waiting()->where('problem_id', $problem->id)->where('updated_at', '>', now()->subMinutes(5))->latest('id')->first();
        if ($submission) {
            // Its result is being waited for already
            $submission->update($data);

            return $submission;
        }
        // The numbers of HackerEarth tell about one problem at a time. On the others, an older one of this problem was forgotten.
        $waiting()->whereHas('problem', fn ($other) => $problem->website === 'HackerEarth' ? $other->where('website', 'HackerEarth') : $other->whereKey($problem->id))
            ->update(['status' => 'error', 'oj_response' => 'Another solution was sent after this one.']);

        $submission = $problem->submissions()->create($data + $mine + ['status' => 'sent', 'oj_response' => '']);
        // HackerEarth has to be asked before the user sends it there
        FetchVerdict::dispatch($submission)->delay($problem->website === 'HackerEarth' ? 0 : FetchVerdict::wait($problem->website));

        return $submission;
    }

    /** The picked options, one on each line, so the submission still makes sense after the problem changes. */
    private function chosen(Request $request, Problem $problem): array
    {
        $options = $problem->details['options'];
        $picked = $request->validate([
            'answers' => 'required|array|max:'.count($options),
            'answers.*' => 'integer|distinct|min:0|max:'.(count($options) - 1),
        ], ['answers.required' => 'Choose an answer.'])['answers'];
        sort($picked);

        return ['code' => implode("\n", array_map(fn ($i) => $options[$i], $picked)), 'language' => 'text'];
    }

    // Show a single submission
    public function show($id)
    {
        $submission = Submission::with(['owner:user_handle,name', 'problem'])->findOrFail($id);
        $isOwner = $submission->owner_id === Auth::user()->user_handle;
        // Its result is a surprise until the results of the contest are shown
        abort_if(Submission::whereKey($submission->id)->withoutHidden(Auth::user())->doesntExist(), 404);

        // Nobody copies during a contest
        $locked = ! $isOwner && (GroupEvent::hidesCode(Auth::user(), $submission)
            // The answer of a quiz is only for who solved it
            || ($submission->problem->isQuiz() && ! Submission::where('owner_id', Auth::user()->user_handle)
                ->where('problem_id', $submission->problem_id)->where('status', 'done')->where('result', 'succeeded')->exists()));

        return Inertia::render('submissions/Show', [
            'locked' => $locked,
            'submission' => ($locked ? ['code' => '', 'judge_results' => null] : []) + $submission->only([
                'id', 'status', 'result', 'oj_response', 'judge_results', 'language', 'code', 'original_link', 'created_at',
            ]) + [
                'owner' => $submission->owner->name,
                'standing' => $locked ? null : $submission->standing(),
                'hint_status' => $isOwner ? $submission->hint_status : null,
                'hint' => $isOwner ? $submission->ai_response : null,
            ],
            'problem' => $submission->problem->only(['problem_handle', 'title']) + [
                'samples' => $submission->problem->sampleTests(),
                'quiz' => $submission->problem->isQuiz(),
                'own' => $submission->problem->isOwn(),
            ],
            'isOwner' => $isOwner,
        ]);
    }

    public function generateAiHint($id)
    {
        $submission = Submission::findOrFail($id);
        abort_unless($submission->owner_id === Auth::user()->user_handle, 403);

        if ($submission->problem->isQuiz() || trim($submission->code) === '') {
            return back()->withErrors(['hint' => 'There are no AI hints for this kind of problem.']);
        }

        // One hint per submission. A worker that died must not block it forever.
        $waiting = in_array($submission->hint_status, ['queued', 'running'], true)
            && $submission->hint_requested_at?->gt(now()->subMinutes(15));

        if ($submission->ai_response || $waiting) {
            return back();
        }

        if (in_array($submission->status, ['queued', 'running', 'sent'], true)) {
            return back()->withErrors(['hint' => 'Wait for the tests to finish first.']);
        }

        if (GroupEvent::inContest(Auth::user(), $submission->problem_id)) {
            return back()->withErrors(['hint' => 'AI hints are off for this problem until the contest ends.']);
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
