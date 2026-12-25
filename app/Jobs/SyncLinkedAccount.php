<?php

namespace App\Jobs;

use App\Models\LinkedAccount;
use App\Models\Submission;
use App\Services\Sources\ProfileReader;
use App\Services\Sources\SolveSync;
use App\Services\Sources\UnknownAccount;
use App\Services\UserStats;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Reads what a user solved on another site and their numbers there, after they ask for it. */
class SyncLinkedAccount implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 280;

    public bool $deleteWhenMissingModels = true;

    /** The name is kept too: a change after this was queued has a job of its own. */
    public function __construct(public LinkedAccount $account, public string $handle) {}

    public function handle(SolveSync $sync, ProfileReader $profiles): void
    {
        if ($this->account->handle !== $this->handle) {
            return;
        }

        try {
            if (! $this->account->proven()) {
                if (! $profiles->shows($this->account, $this->account->code())) {
                    $this->account->update(['status' => 'unproven', 'error' => 'The code is not in your profile there yet. Save it there and try again.']);

                    return;
                }
                $this->account->update(['profile' => []]);
            }

            $lists = in_array($this->account->website, LinkedAccount::LISTS_SOLVED, true);
            if ($lists) {
                $finished = $sync->run($this->account);
                Submission::countSolves($this->account->solves());
                rescue(fn () => app(UserStats::class)->award($this->account->user));
                if (! $finished) {
                    $this->account->save();
                    self::dispatch($this->account, $this->handle);

                    return;
                }
            }

            try {
                $this->account->profile = $profiles->read($this->account);
            } catch (HttpClientException $e) {
                // The solved problems were read: that is worth keeping, with the numbers of the last time
                throw_unless($lists, $e);
                Log::warning('Reading a profile failed', ['website' => $this->account->website, 'error' => $e->getMessage()]);
            }
        } catch (UnknownAccount) {
            $this->account->update(['status' => 'failed', 'error' => 'There is no user with this name there.']);

            return;
        }

        $this->account->update(['status' => 'done', 'error' => null, 'synced_at' => now()]);
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('Reading solved problems failed', ['website' => $this->account->website, 'error' => $e?->getMessage()]);
        $this->account->update(['status' => 'failed', 'error' => 'The other site did not answer. Try again later.']);
    }
}
