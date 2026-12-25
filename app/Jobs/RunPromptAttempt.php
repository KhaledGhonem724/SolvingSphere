<?php

namespace App\Jobs;

use App\Models\PromptAttempt;
use App\Models\User;
use App\Services\Arena\CodeWriter;
use App\Services\Arena\PythonSandbox;
use App\Services\Arena\Scorer;
use App\Services\UserStats;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Throwable;

class RunPromptAttempt implements ShouldQueue
{
    use Queueable;

    /** Every try costs a model call, so the player decides whether to try again. */
    public int $tries = 1;

    /** One model call and one sandbox run. Must stay below retry_after in config/queue.php. */
    public int $timeout = 240;

    public function __construct(public PromptAttempt $attempt) {}

    public function handle(CodeWriter $writer, PythonSandbox $sandbox, Scorer $scorer): void
    {
        $attempt = $this->attempt;
        $attempt->update(['status' => 'running']);

        $answer = $writer->write($attempt->prompt);
        $attempt->update([
            'code' => $answer['code'],
            'model' => $answer['model'],
            'prompt_tokens' => $answer['prompt_tokens'],
            'completion_tokens' => $answer['completion_tokens'],
            'model_ms' => $answer['ms'],
        ]);

        $tests = $attempt->problem->tests;
        $runs = $sandbox->run($answer['code'], $tests->pluck('input')->all());

        $results = [];
        foreach ($tests as $i => $test) {
            $passed = $runs[$i]['error'] === null && $scorer->matches($runs[$i]['output'], $test->expected);
            $results[] = [
                'sample' => $test->is_sample,
                'passed' => $passed,
                'ms' => $runs[$i]['ms'],
                // Hidden tests stay hidden: error text could contain their input
                'output' => $test->is_sample ? mb_substr($runs[$i]['output'], 0, 2000) : null,
                'error' => $test->is_sample ? $runs[$i]['error'] : null,
            ];
        }

        $passed = count(array_filter($results, fn ($result) => $result['passed']));
        $parts = $scorer->parts(
            $passed, count($results), $attempt->number, mb_strlen($attempt->prompt), (int) max([0, ...array_column($runs, 'ms')]),
        );

        $attempt->update([
            'status' => 'done',
            'passed' => $passed,
            'total' => count($results),
            'results' => $results,
            'score_parts' => $parts,
            'score' => array_sum($parts),
        ]);

        // A problem with the badges must not fail the attempt
        rescue(fn () => app(UserStats::class)->award(User::findOrFail($attempt->owner_id)));
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Prompt attempt failed', ['attempt' => $this->attempt->id, 'error' => $e?->getMessage()]);

        $this->attempt->update([
            'status' => 'error',
            'error' => $e instanceof ConnectionException
                ? 'The AI is switched off or took too long to answer.'
                : 'Something went wrong while running this attempt.',
        ]);
    }
}
