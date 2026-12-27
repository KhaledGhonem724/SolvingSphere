<?php

namespace App\Services\Arena;

use App\Models\Problem;
use App\Models\Submission;

/** Whether an answer is right: that of a quiz, or code on the tests of the problem, in the isolated sandbox. */
class Verdict
{
    public function __construct(private Judge $judge) {}

    /** @return array{bool, string, ?list<array>} solved, what to say, and each test */
    public function of(Problem $problem, string $language, string $code): array
    {
        return $problem->isQuiz() ? $this->quiz($problem, $code) : $this->tests($problem, $language, $code);
    }

    /** @return array{bool, string, null} */
    private function quiz(Problem $problem, string $answer): array
    {
        if ($problem->type === 'output') {
            $right = $this->judge->matches($problem, $answer, $problem->judge['answer']);
        } else {
            $picked = explode("\n", $answer);
            $right = array_diff($picked, $problem->judge['answers']) === [] && array_diff($problem->judge['answers'], $picked) === [];
        }

        return [$right, $right ? 'Right answer' : 'Wrong answer', null];
    }

    /** @return array{bool, string, list<array>} */
    private function tests(Problem $problem, string $language, string $code): array
    {
        // Tests can be big, and they are here twice while the sandbox gets them
        ini_set('memory_limit', '512M');
        $samples = count($problem->sampleTests());
        $tests = [...$problem->sampleTests(), ...$problem->hiddenTests()];
        try {
            $runs = $this->judge->test($problem, $language, $code, $tests, $samples, $problem->judge['checker'] ?? null);
        } catch (CompileError $e) {
            return [false, Submission::NOT_COMPILED, [['passed' => false, 'compiler' => true, 'output' => '', 'error' => $e->getMessage(), 'ms' => null, 'mb' => null]]];
        }

        $results = [];
        $failure = null;
        foreach ($runs as $i => ['passed' => $passed, 'output' => $output, 'error' => $error, 'ms' => $ms, 'mb' => $mb]) {
            $cost = ['ms' => $ms, 'mb' => $mb] + ($error === Sandbox::NOT_RUN ? ['skipped' => true] : []);
            if ($i < $samples) {
                $results[] = ['passed' => $passed, 'output' => $output, 'error' => $error] + $cost;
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
}
