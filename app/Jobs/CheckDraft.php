<?php

namespace App\Jobs;

use App\Models\ProblemDraft;
use App\Services\Workshop\DraftCheck;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** One step of the check of a problem. The next step goes to the end of the queue. */
class CheckDraft implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 280;

    public function __construct(private int $draftId, private string $checkId) {}

    public function handle(DraftCheck $check): void
    {
        // Big tests, and what the programs print
        ini_set('memory_limit', '512M');
        $draft = ProblemDraft::with('problem')->find($this->draftId);
        // The author stopped it, or changed the problem
        if ($draft?->check_id !== $this->checkId) {
            return;
        }

        $more = $check->step($draft);
        $saved = ProblemDraft::whereKey($draft->id)->where('check_id', $this->checkId)->update([
            'report' => json_encode($draft->report, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            'passed_hash' => $draft->passed_hash,
        ] + ($more ? [] : ['check_id' => null]));
        if ($more && $saved) {
            self::dispatch($this->draftId, $this->checkId);
        }
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Checking a problem failed', ['draft' => $this->draftId, 'error' => $e?->getMessage()]);
        $draft = ProblemDraft::where('check_id', $this->checkId)->find($this->draftId);
        $draft?->forceFill(['check_id' => null, 'report' => ['error' => ['message' => 'The check itself failed. Start it again.', 'values' => (object) [], 'detail' => '']] + $draft->report])->save();
    }
}
