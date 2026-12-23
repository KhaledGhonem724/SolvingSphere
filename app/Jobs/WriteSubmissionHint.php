<?php

namespace App\Jobs;

use App\Models\Submission;
use App\Services\HintWriter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Throwable;

class WriteSubmissionHint implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 5;

    /** Must stay below retry_after in config/queue.php. */
    public int $timeout = 240;

    public function __construct(public Submission $submission) {}

    public function handle(HintWriter $writer): void
    {
        $this->submission->update(['hint_status' => 'running']);
        $this->submission->update(['ai_response' => $writer->write($this->submission), 'hint_status' => 'done']);
    }

    public function failed(?Throwable $e): void
    {
        Log::error('AI hint failed', ['submission' => $this->submission->id, 'error' => $e?->getMessage()]);

        // Clearing the time gives the hint back to the user's daily allowance
        $this->submission->update([
            'hint_status' => $e instanceof ConnectionException ? 'offline' : 'error',
            'hint_requested_at' => null,
        ]);
    }
}
