<?php

namespace App\Http\Controllers\Contests;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Submissions\ReadsAnswers;
use App\Jobs\JudgeTrialTry;
use App\Models\ContestTrial;
use App\Models\Problem;
use App\Models\TrialTry;
use App\Support\Markdown;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** A contest as its testers play it, before anybody else sees it. */
class TrialController extends Controller implements HasMiddleware
{
    use ReadsAnswers;

    /** Nobody else is told that there is a trial. */
    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            abort_unless($request->route('trial')->user_id === $request->user()->user_handle, 404);

            return $next($request);
        }];
    }

    public function show(ContestTrial $trial): Response
    {
        return Inertia::render('trials/Show', ['trial' => fn () => $this->frame($trial)]);
    }

    public function start(ContestTrial $trial): RedirectResponse
    {
        if ($trial->state() === 'waiting') {
            if ($trial->event->allProblems()->doesntExist()) {
                throw ValidationException::withMessages(['start' => 'This contest has no problems yet.']);
            }
            $trial->update(['started_at' => now()]);
        }

        return to_route('trials.show', $trial);
    }

    public function problem(ContestTrial $trial, string $handle): Response
    {
        $problem = $this->find($trial, $handle);
        $tries = fn () => $trial->tries()->where('problem_id', $problem->id)->latest('id');

        return Inertia::render('trials/Problem', [
            'trial' => fn () => $this->frame($trial),
            'problem' => fn () => $problem->only(['problem_handle', 'title', 'type', 'details']) + [
                'html' => Markdown::html($problem->statement),
                'samples' => $problem->sampleTests(),
                'hiddenTests' => $problem->countHiddenTests(),
                'languages' => $problem->languages(),
                'limits' => $problem->isQuiz() ? null : array_map($problem->limits(...), array_combine($problem->languages(), $problem->languages())),
            ],
            'last' => fn () => $tries()->first()?->only(['id', 'status', 'result', 'oj_response', 'judge_results', 'language', 'code']),
            'tries' => fn () => $tries()->limit(20)->get()->map(fn (TrialTry $try) => $try->only(['id', 'status', 'result', 'oj_response', 'language'])
                + ['minutes' => (int) $trial->started_at->diffInMinutes($try->created_at)]),
        ]);
    }

    public function send(Request $request, ContestTrial $trial, string $handle): RedirectResponse
    {
        $problem = $this->find($trial, $handle);
        if ($trial->state() !== 'running') {
            throw ValidationException::withMessages(['code' => 'The time of the trial is over.']);
        }
        $try = $trial->tries()->create($this->answer($request, $problem) + ['problem_id' => $problem->id]);
        // A quiz has nothing to run
        $problem->isQuiz() ? JudgeTrialTry::dispatchSync($try) : JudgeTrialTry::dispatch($try);

        return to_route('trials.problem', [$trial, $handle]);
    }

    public function run(Request $request, ContestTrial $trial, string $handle): JsonResponse
    {
        return $this->runSamples($request, $this->find($trial, $handle));
    }

    public function ran(ContestTrial $trial, string $handle, string $run): JsonResponse
    {
        return $this->sampleRun($run);
    }

    /** What the tester says about one problem. Until the contest begins it can be changed. */
    public function note(Request $request, ContestTrial $trial, string $handle): RedirectResponse
    {
        $problem = $this->find($trial, $handle);
        $data = $request->validate(['level' => ['nullable', Rule::in(ContestTrial::LEVELS)], 'text' => 'nullable|string|max:3000']);
        $trial->update(['notes' => [$problem->id => ['level' => $data['level'] ?? null, 'text' => trim($data['text'] ?? '')]] + ($trial->notes ?? [])]);

        return back()->with('success', 'Your note is saved. The author of the problem reads it.');
    }

    /** Only after the start of the trial, and until that of the contest. */
    private function find(ContestTrial $trial, string $handle): Problem
    {
        abort_unless(in_array($trial->state(), ['running', 'over'], true), 404);
        $problem = $trial->event->allProblems()->where('problem_handle', $handle)->first();
        abort_unless($problem?->canBeJudged(), 404);

        return $problem;
    }

    private function frame(ContestTrial $trial): array
    {
        $event = $trial->event;
        $state = $trial->state();
        $problems = in_array($state, ['running', 'over'], true) ? $event->allProblems : collect();
        $cells = $trial->cells($problems->pluck('id')->all());

        return $trial->only(['id', 'started_at']) + [
            'title' => $event->title, 'round' => $event->round, 'url' => "/trials/{$trial->id}", 'contest_url' => $event->url(),
            'state' => $state, 'now' => now(), 'ends_at' => $trial->endsAt(),
            // How long it takes, and the last moment to begin
            'starts_at' => $event->starts_at, 'contest_ends_at' => $event->ends_at,
            'html' => Markdown::html($event->description),
            'problems' => $problems->values()->map(fn (Problem $problem, int $index) => $problem->only(['problem_handle', 'title']) + [
                // What another site judges cannot be tried here
                'here' => $problem->canBeJudged(), 'cell' => $cells[$index],
                'note' => $trial->notes[$problem->id] ?? null,
            ]),
        ];
    }
}
