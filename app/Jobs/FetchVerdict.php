<?php

namespace App\Jobs;

use App\Models\ExternalSolve;
use App\Models\LinkedAccount;
use App\Models\Submission;
use App\Services\Sources\UnknownAccount;
use App\Services\Sources\VerdictReader;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Waits for the result of a solution that a user is sending on another site. The user sends it there themselves:
 * we never have their password. Each look is a job of its own, so nothing waits in between.
 */
class FetchVerdict implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public bool $deleteWhenMissingModels = true;

    /** Seconds before the first looks. Later ones are further apart. AtCoder Problems is some minutes behind AtCoder. */
    private const WAIT = ['Codeforces' => 8, 'HackerEarth' => 10, 'AtCoder' => 30];

    /** Between 10 and 20 minutes, depending on the site */
    private const LOOKS = 25;

    /** @param ?array{solved: int, submissions: int, seen?: int} $before What HackerEarth said before the user sent it */
    public function __construct(public Submission $submission, public int $look = 0, public ?array $before = null) {}

    public static function wait(string $website, int $look = 0): int
    {
        return min(60, self::WAIT[$website] + 5 * intdiv($look, 3));
    }

    public function handle(VerdictReader $reader): void
    {
        $submission = $this->submission;
        if ($submission->status !== 'sent') {
            return;
        }
        $problem = $submission->problem;
        $account = LinkedAccount::firstWhere(['user_id' => $submission->owner_id, 'website' => $problem->website]);
        if (! $account?->proven() || ! $problem->external) {
            $this->giveUp('Link your account on that site first.');

            return;
        }

        try {
            $verdict = $problem->website === 'HackerEarth' ? $this->byNumbers($reader->numbers($account)) : $reader->read($account, $problem->external, $submission);
        } catch (HttpClientException|UnknownAccount $e) {
            Log::info('Reading a result failed', ['website' => $problem->website, 'error' => $e->getMessage()]);
            $verdict = null;
        }

        if ($verdict) {
            $this->keep($verdict);
        } elseif ($this->look >= self::LOOKS) {
            $this->giveUp('We saw no new solution in your account there.');
        } else {
            self::dispatch($submission, $this->look + 1, $this->before)->delay(self::wait($problem->website, $this->look));
        }
    }

    /** One more solved problem since the user went there means that this one was accepted. */
    private function byNumbers(array $now): ?array
    {
        $this->before ??= $now;
        $result = fn (bool $solved, string $message) => compact('solved', 'message') + ['language' => null, 'link' => null, 'at' => now()->getTimestamp(), 'ms' => null, 'mb' => null, 'test' => null];

        if ($now['solved'] > $this->before['solved']) {
            return $result(true, 'Accepted');
        }
        if ($now['submissions'] > $this->before['submissions']) {
            // The number of solved problems can come a little after the number of solutions
            $this->before['seen'] = ($this->before['seen'] ?? 0) + 1;

            return $this->before['seen'] > 2 ? $result(false, 'Not accepted, or it was solved there before') : null;
        }

        return null;
    }

    private function keep(array $verdict): void
    {
        $submission = $this->submission;
        // When it was sent there, so that contests here are fair
        $submission->created_at = now()->setTimestamp($verdict['at']);
        $submission->original_link = $verdict['link'];
        if ($verdict['language']) {
            $submission->language = VerdictReader::language($verdict['language']);
        }

        if ($verdict['solved']) {
            ExternalSolve::upsert([
                'user_id' => $submission->owner_id, 'external_problem_id' => $submission->problem->external->id, 'verified' => true, 'solved_at' => $submission->created_at,
            ], ['user_id', 'external_problem_id'], ['verified']);
        }
        $submission->finish($verdict['solved'], $verdict['message'], $verdict['ms'] === null ? null : [
            ['passed' => $verdict['solved'], 'remote' => true, 'test' => $verdict['test'], 'output' => '', 'error' => null, 'ms' => $verdict['ms'], 'mb' => $verdict['mb']],
        ]);
    }

    private function giveUp(string $why): void
    {
        $this->submission->update(['status' => 'error', 'oj_response' => $why]);
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Reading a result failed', ['submission' => $this->submission->id, 'error' => $e?->getMessage()]);
        $this->giveUp('The other site did not answer. Try again later.');
    }
}
