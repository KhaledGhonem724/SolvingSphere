<?php

namespace App\Jobs;

use App\Models\Submission;
use App\Services\Arena\Verdict;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Checks a submission: its answer when it is a quiz, else its code on the tests of the problem, in the isolated sandbox. */
class JudgeSubmission implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public Submission $submission) {}

    public function handle(Verdict $verdict): void
    {
        $this->submission->update(['status' => 'running']);

        [$solved, $message, $results] = $verdict->of($this->submission->problem, $this->submission->language, $this->submission->code);

        $this->submission->finish($solved, $message, $results);
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Judging failed', ['submission' => $this->submission->id, 'error' => $e?->getMessage()]);

        $this->submission->update(['status' => 'error', 'oj_response' => 'Something went wrong while running this code.']);
    }
}
