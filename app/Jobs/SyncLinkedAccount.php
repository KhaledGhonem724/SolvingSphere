<?php

namespace App\Jobs;

use App\Models\LinkedAccount;
use App\Services\Sources\SolveSync;
use App\Services\Sources\UnknownAccount;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Reads what a user solved on another site, after they ask for it. */
class SyncLinkedAccount implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 280;

    public bool $deleteWhenMissingModels = true;

    /** The name is kept too: a change after this was queued has a job of its own. */
    public function __construct(public LinkedAccount $account, public string $handle) {}

    public function handle(SolveSync $sync): void
    {
        if ($this->account->handle !== $this->handle) {
            return;
        }

        try {
            $complete = $sync->run($this->account);
        } catch (UnknownAccount) {
            $this->account->update(['status' => 'failed', 'error' => 'There is no user with this name there.']);

            return;
        }

        $this->account->fill($complete ? ['status' => 'done', 'error' => null, 'synced_at' => now()] : [])->save();
        if (! $complete) {
            self::dispatch($this->account, $this->handle);
        }
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('Reading solved problems failed', ['website' => $this->account->website, 'error' => $e?->getMessage()]);
        $this->account->update(['status' => 'failed', 'error' => 'The other site did not answer. Try again later.']);
    }
}
