<?php

namespace App\Services\Arena;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Runs untrusted code away from the server: inside WebAssembly, in a Node process
 * that cannot write files, start programs or read anything but the runner itself.
 */
abstract class Sandbox
{
    /** The runner in the sandbox folder. */
    protected const RUNNER = '';

    /** More options for Node. */
    protected const OPTIONS = [];

    /**
     * @param  list<string>  $inputs
     * @return list<array{output: string, error: ?string, ms: ?int}> One result per input, in order.
     */
    public function run(string $code, array $inputs): array
    {
        $process = new Process([
            // Found here because the process itself gets no PATH
            (new ExecutableFinder)->find($node = config('services.arena_sandbox.node'), $node),
            '--permission',
            '--disallow-code-generation-from-strings',
            ...static::OPTIONS,
            '--allow-fs-read='.base_path('node_modules').DIRECTORY_SEPARATOR,
            '--allow-fs-read='.base_path('sandbox').DIRECTORY_SEPARATOR,
            '--allow-fs-read='.base_path('package.json'),
            base_path('sandbox/'.static::RUNNER),
        ], base_path(), $this->emptyEnvironment());

        $process->setInput(json_encode(['code' => $code, 'inputs' => $inputs], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        $process->setTimeout(config('services.arena_sandbox.timeout'));

        $timedOut = false;
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            $timedOut = true;
        }

        $results = [];
        foreach (explode("\n", $process->getOutput()) as $line) {
            $row = json_decode($line, true);
            if (is_array($row) && isset($row['index'], $row['output'])) {
                $results[$row['index']] = ['output' => $row['output'], 'error' => $row['error'], 'ms' => $row['ms']];
            }
        }

        if (! $timedOut && $results === [] && $inputs !== []) {
            throw new \RuntimeException('Sandbox failed to start: '.mb_substr($process->getErrorOutput(), 0, 500));
        }

        // Tests after the one that hung or crashed never ran
        $missing = ['output' => '', 'error' => $timedOut ? 'Time limit exceeded' : 'The program crashed', 'ms' => null];

        return array_map(fn ($index) => $results[$index] ?? $missing, array_keys($inputs));
    }

    /** Hide every variable (keys, passwords) from the process, keeping what Windows needs to start it. */
    private function emptyEnvironment(): array
    {
        $names = array_keys(getenv() + $_ENV + $_SERVER);

        return ['SystemRoot' => getenv('SystemRoot') ?: false] + array_fill_keys($names, false);
    }
}
