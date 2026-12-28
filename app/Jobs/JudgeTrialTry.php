<?php

namespace App\Jobs;

use App\Models\TrialTry;
use App\Services\Arena\Verdict;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Judges a solution of a trial as in the contest. Only its own row learns the result. */
class JudgeTrialTry implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public TrialTry $try) {}

    public function handle(Verdict $verdict): void
    {
        $this->try->update(['status' => 'running']);
        [$solved, $message, $results] = $verdict->of($this->try->problem, $this->try->language, $this->try->code);
        $this->try->update(['status' => 'done', 'result' => $solved ? 'succeeded' : 'failed', 'oj_response' => $message, 'judge_results' => $results]);
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Judging a trial failed', ['try' => $this->try->id, 'error' => $e?->getMessage()]);
        $this->try->update(['status' => 'error', 'oj_response' => 'Something went wrong while running this code.']);
    }
}
