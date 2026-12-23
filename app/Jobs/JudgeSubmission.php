<?php

namespace App\Jobs;

use App\Models\ProblemReview;
use App\Models\Submission;
use App\Services\Arena\CompileError;
use App\Services\Arena\Judge;
use App\Services\Arena\Sandbox;
use App\Services\UserStats;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Checks a submission: its answer when it is a quiz, else its code on the tests of the problem, in the isolated sandbox. */
class JudgeSubmission implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public Submission $submission) {}

    public function handle(Judge $judge): void
    {
        $this->submission->update(['status' => 'running']);

        [$solved, $message, $results] = $this->submission->problem->isQuiz() ? $this->quiz($judge) : $this->tests($judge);

        // Before the result is shown, so the page gets both. A problem here must not fail the judging.
        rescue(fn () => ProblemReview::record($this->submission, $solved));

        $this->submission->update([
            'status' => 'done',
            'result' => $solved ? 'succeeded' : 'failed',
            'oj_response' => $message,
            'judge_results' => $results,
        ]);

        // A problem with the badges must not fail the judging
        rescue(fn () => app(UserStats::class)->award($this->submission->owner));
    }

    /** @return array{bool, string, null} */
    private function quiz(Judge $judge): array
    {
        $problem = $this->submission->problem;
        $answer = $this->submission->code;

        if ($problem->type === 'output') {
            $right = $judge->matches($problem, $answer, $problem->judge['answer']);
        } else {
            $picked = explode("\n", $answer);
            $right = array_diff($picked, $problem->judge['answers']) === [] && array_diff($problem->judge['answers'], $picked) === [];
        }

        return [$right, $right ? 'Right answer' : 'Wrong answer', null];
    }

    /** @return array{bool, string, list<array>} */
    private function tests(Judge $judge): array
    {
        $problem = $this->submission->problem;
        $samples = count($problem->sampleTests());
        $tests = [...$problem->sampleTests(), ...$problem->hiddenTests()];
        $language = $this->submission->language;
        try {
            $runs = $judge->run($language, $this->submission->code, array_column($tests, 'input'), $problem->details['schema'] ?? '', $problem->limits($language));
        } catch (CompileError $e) {
            return [false, 'The code does not compile', [['passed' => false, 'compiler' => true, 'output' => '', 'error' => $e->getMessage(), 'ms' => null, 'mb' => null]]];
        }

        $results = [];
        $failure = null;
        foreach ($tests as $i => $test) {
            ['output' => $output, 'error' => $error, 'ms' => $ms, 'mb' => $mb] = $runs[$i];
            $cost = ['ms' => $ms, 'mb' => $mb] + ($error === Sandbox::NOT_RUN ? ['skipped' => true] : []);
            $passed = $error === null && $judge->matches($problem, $output, $test['output']);

            if ($i < $samples) {
                $results[] = ['passed' => $passed, 'output' => mb_substr($output, 0, 2000), 'error' => $error] + $cost;
                $failure ??= $passed ? null : mb_substr($error ?? 'Wrong answer', 0, 250);
            } else {
                // A program can print its input or put it in an error, so none of that is kept
                $results[] = ['passed' => $passed, 'hidden' => true, 'output' => '', 'error' => null] + $cost;
                $failure ??= match (true) {
                    $passed => null,
                    $error === null => 'Wrong answer on a hidden test',
                    in_array($error, [Sandbox::OUT_OF_TIME, Sandbox::OUT_OF_MEMORY], true) => $error,
                    default => 'The program stops with an error on a hidden test',
                };
            }
        }

        $solved = $results !== [] && $failure === null;

        return [$solved, $failure ?? (count($tests) > $samples ? 'Passed all the tests' : 'Passed the sample tests'), $results];
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Judging failed', ['submission' => $this->submission->id, 'error' => $e?->getMessage()]);

        $this->submission->update(['status' => 'error', 'oj_response' => 'Something went wrong while running this code.']);
    }
}
