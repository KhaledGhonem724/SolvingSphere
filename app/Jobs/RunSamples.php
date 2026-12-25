<?php

namespace App\Jobs;

use App\Models\Problem;
use App\Services\Arena\CompileError;
use App\Services\Arena\Judge;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Runs code on the samples of a problem only, to try it before sending it. Nothing of it is kept but for some minutes. */
class RunSamples implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    /** @param  string  $key  Where the page looks for the result */
    public function __construct(private string $key, private Problem $problem, private string $language, private string $code) {}

    public function handle(Judge $judge): void
    {
        $samples = $this->problem->sampleTests();
        try {
            $runs = $judge->run($this->language, $this->code, array_column($samples, 'input'), $this->problem->details['schema'] ?? '', $this->problem->limits($this->language));
        } catch (CompileError $e) {
            $this->keep(['status' => 'done', 'compiler' => $e->getMessage(), 'runs' => []]);

            return;
        }

        $this->keep(['status' => 'done', 'compiler' => null, 'runs' => array_map(fn ($run, $sample) => [
            'passed' => $run['error'] === null && $judge->matches($this->problem, $run['output'], $sample['output']),
            'output' => mb_substr($run['output'], 0, 2000),
            'error' => $run['error'],
        ], $runs, $samples)]);
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Running samples failed', ['problem' => $this->problem->id, 'error' => $e?->getMessage()]);
        $this->keep(['status' => 'error', 'compiler' => null, 'runs' => []]);
    }

    private function keep(array $result): void
    {
        Cache::put($this->key, $result, now()->addMinutes(10));
    }
}
