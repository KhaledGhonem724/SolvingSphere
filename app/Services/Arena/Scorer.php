<?php

namespace App\Services\Arena;

/**
 * Score out of 100: 60 for correct answers, then 20 for few attempts, 10 for a short
 * prompt and 10 for fast code. The last three count only when every test passes.
 */
class Scorer
{
    /** @return array{correctness: int, attempts: int, brevity: int, speed: int} */
    public function parts(int $passed, int $total, int $attempt, int $promptLength, int $slowestMs): array
    {
        $solved = $total > 0 && $passed === $total;

        return [
            'correctness' => $total > 0 ? intdiv(60 * $passed, $total) : 0,
            'attempts' => $solved ? max(0, 25 - 5 * $attempt) : 0,
            'brevity' => $solved ? ($promptLength <= 400 ? 10 : ($promptLength <= 800 ? 5 : 0)) : 0,
            'speed' => $solved ? ($slowestMs <= 500 ? 10 : ($slowestMs <= 2000 ? 5 : 0)) : 0,
        ];
    }

    /** Trailing spaces and blank lines at the end do not matter. */
    public function matches(string $output, string $expected): bool
    {
        $normalize = fn (string $text) => rtrim(implode("\n", array_map('rtrim', preg_split('/\R/', $text))));

        return $normalize($output) === $normalize($expected);
    }
}
