<?php

namespace App\Services\Sources;

use App\Models\ExternalProblem;
use App\Models\LinkedAccount;
use App\Models\Submission;
use Illuminate\Support\Collection;

/**
 * What the judge of another site said about a solution that a user sent there, read from their proven account.
 * It runs the hidden tests of the problem, which we never have.
 */
class VerdictReader
{
    private const CODEFORCES = [
        'OK' => 'Accepted',
        'WRONG_ANSWER' => 'Wrong answer',
        'TIME_LIMIT_EXCEEDED' => 'Time limit exceeded',
        'MEMORY_LIMIT_EXCEEDED' => 'Memory limit exceeded',
        'RUNTIME_ERROR' => 'Runtime error',
        'COMPILATION_ERROR' => 'The code does not compile',
    ];

    private const ATCODER = [
        'AC' => 'Accepted',
        'WA' => 'Wrong answer',
        'TLE' => 'Time limit exceeded',
        'MLE' => 'Memory limit exceeded',
        'RE' => 'Runtime error',
        'CE' => 'The code does not compile',
    ];

    public function __construct(private SourceApi $api, private ProfileReader $profiles) {}

    /**
     * The newest solution that was sent there since the user took this one with them.
     *
     * @return array{solved: bool, message: string, language: ?string, link: string, at: int, ms: ?int, mb: ?int, test: ?int}|null Null when there is none, or its judge is still busy
     */
    public function read(LinkedAccount $account, ExternalProblem $problem, Submission $submission): ?array
    {
        // Two clocks are never the same
        $since = $submission->created_at->getTimestamp() - 60;
        $tries = $account->website === 'Codeforces' ? $this->codeforces($account, $problem) : $this->atcoder($account, $problem, $since);

        $last = $tries->where('at', '>=', $since)->sortByDesc('at')->first();
        // One solution there is one solution here
        $known = $last && Submission::where('owner_id', $submission->owner_id)->where('original_link', $last['link'])->whereKeyNot($submission->id)->exists();

        return ! $last || $known || $last['message'] === null ? null : $last;
    }

    private function codeforces(LinkedAccount $account, ExternalProblem $problem): Collection
    {
        [, $contest, $index] = preg_match('/^(\d+)(\w+)$/', $problem->code, $match) ? $match : ['', 0, ''];
        $tries = $this->api->codeforces('contest.status', ['contestId' => $contest, 'handle' => $account->handle, 'from' => 1, 'count' => 30])->throw()->json('result') ?? [];

        return collect($tries)->where('problem.index', $index)->map(function ($try) use ($contest) {
            $verdict = $try['verdict'] ?? 'TESTING';
            $judged = ! in_array($verdict, ['TESTING', 'SUBMITTED'], true);
            $stopped = $judged && ! in_array($verdict, ['OK', 'COMPILATION_ERROR'], true);

            return [
                'solved' => $verdict === 'OK',
                'message' => $judged ? self::CODEFORCES[$verdict] ?? 'Not accepted' : null,
                'language' => $try['programmingLanguage'] ?? null,
                'link' => "https://codeforces.com/contest/{$contest}/submission/{$try['id']}",
                'at' => $try['creationTimeSeconds'],
                'ms' => $try['timeConsumedMillis'] ?? null,
                'mb' => isset($try['memoryConsumedBytes']) ? (int) round($try['memoryConsumedBytes'] / 1048576) : null,
                'test' => $stopped && isset($try['passedTestCount']) ? $try['passedTestCount'] + 1 : null,
            ];
        });
    }

    /** From AtCoder Problems, which reads the solutions of AtCoder a little later. */
    private function atcoder(LinkedAccount $account, ExternalProblem $problem, int $since): Collection
    {
        $tries = $this->api->atcoder('atcoder-api/v3/user/submissions', ['user' => $account->handle, 'from_second' => $since])->throw()->json() ?? [];

        return collect($tries)->where('problem_id', $problem->code)->map(fn ($try) => [
            'solved' => $try['result'] === 'AC',
            // While it is judged they show "WJ" or how many tests are done, such as "3/12"
            'message' => preg_match('~^(WJ|WR|\d+/\d+.*)$~', $try['result']) ? null : self::ATCODER[$try['result']] ?? 'Not accepted',
            'language' => $try['language'] ?? null,
            'link' => "https://atcoder.jp/contests/{$try['contest_id']}/submissions/{$try['id']}",
            'at' => $try['epoch_second'],
            'ms' => $try['execution_time'] ?? null,
            'mb' => null,
            'test' => null,
        ]);
    }

    /**
     * HackerEarth shows everyone only how many problems a user solved and how many solutions they sent.
     *
     * @return array{solved: int, submissions: int}
     */
    public function numbers(LinkedAccount $account): array
    {
        $numbers = $this->profiles->read($account);

        return ['solved' => $numbers['solved'], 'submissions' => $numbers['submissions']];
    }

    /** Our name for a language of another site. It may be one that does not run here. */
    public static function language(?string $name): string
    {
        return match (1) {
            preg_match('/c\+\+|g\+\+|clang\+\+/i', $name ?? '') => 'cpp',
            preg_match('/c#|mono|csharp/i', $name ?? '') => 'csharp',
            preg_match('/pypy|python|cython/i', $name ?? '') => 'python',
            preg_match('/javascript|node|typescript/i', $name ?? '') => 'javascript',
            preg_match('/\bjava\b/i', $name ?? '') => 'java',
            preg_match('/^go\b/i', $name ?? '') => 'go',
            preg_match('/^(gnu )?c(\d+)?\b/i', $name ?? '') => 'c',
            default => 'other',
        };
    }
}
