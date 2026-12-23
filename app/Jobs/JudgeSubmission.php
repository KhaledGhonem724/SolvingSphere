<?php

namespace App\Jobs;

use App\Models\ProblemReview;
use App\Models\Submission;
use App\Services\Arena\PythonSandbox;
use App\Services\Arena\Scorer;
use App\Services\UserStats;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Runs a Python submission on the problem's sample tests, in the isolated sandbox. */
class JudgeSubmission implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(public Submission $submission) {}

    public function handle(PythonSandbox $sandbox, Scorer $scorer): void
    {
        $this->submission->update(['status' => 'running']);

        $tests = $this->submission->problem->sampleTests();
        $runs = $sandbox->run($this->submission->code, array_column($tests, 'input'));

        $results = [];
        foreach ($tests as $i => $test) {
            $results[] = [
                'passed' => $runs[$i]['error'] === null && $scorer->matches($runs[$i]['output'], $test['output']),
                'output' => mb_substr($runs[$i]['output'], 0, 2000),
                'error' => $runs[$i]['error'],
                'ms' => $runs[$i]['ms'],
            ];
        }

        $failed = array_values(array_filter($results, fn ($result) => ! $result['passed']))[0] ?? null;

        $solved = $results !== [] && $failed === null;

        // Before the result is shown, so the page gets both. A problem here must not fail the judging.
        rescue(fn () => ProblemReview::record($this->submission, $solved));

        $this->submission->update([
            'status' => 'done',
            'result' => $solved ? 'succeeded' : 'failed',
            'oj_response' => match (true) {
                $failed === null => 'Passed the sample tests',
                $failed['error'] === null => 'Wrong answer',
                default => mb_substr($failed['error'], 0, 250),
            },
            'judge_results' => $results,
        ]);

        // A problem with the badges must not fail the judging
        rescue(fn () => app(UserStats::class)->award($this->submission->owner));
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Judging failed', ['submission' => $this->submission->id, 'error' => $e?->getMessage()]);

        $this->submission->update(['status' => 'error', 'oj_response' => 'Something went wrong while running this code.']);
    }
}
