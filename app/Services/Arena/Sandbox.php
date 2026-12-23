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
    public const OUT_OF_TIME = 'Time limit exceeded';

    public const OUT_OF_MEMORY = 'Memory limit exceeded';

    public const NOT_RUN = 'Not run';

    /** The runner in the sandbox folder. */
    protected const RUNNER = '';

    /** More options for Node. */
    protected const OPTIONS = [];

    /**
     * @param  list<string>  $inputs
     * @param  float  $seconds  For each input
     * @param  int  $megabytes  For the program with its language, at any moment
     * @return list<array{output: string, error: ?string, ms: ?int, mb: ?int}> One result per input, in order.
     */
    public function run(string $code, array $inputs, float $seconds = 10, int $megabytes = 256): array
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

        $process->setInput(json_encode(['code' => $code, 'inputs' => $inputs, 'megabytes' => $megabytes], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        $process->setTimeout(config('services.arena_sandbox.timeout'));

        $timedOut = false;
        try {
            $process->run(function ($type, $data) use ($process, $seconds) {
                // The first line says that the language has started. From here on, silence is a program that takes too long.
                if ($type === Process::OUT && $process->getIdleTimeout() === null) {
                    $process->setIdleTimeout($seconds + 1);
                }
            });
        } catch (ProcessTimedOutException) {
            $timedOut = true;
        }

        $results = [];
        foreach (explode("\n", $process->getOutput()) as $line) {
            $row = json_decode($line, true);
            if (is_array($row) && isset($row['index'], $row['output'])) {
                $error = $row['error'];
                if ($error !== null && preg_match('/^(MemoryError|InternalError: out of memory)/', $error)) {
                    $error = self::OUT_OF_MEMORY;
                }
                if ($row['ms'] > $seconds * 1000) {
                    $error = self::OUT_OF_TIME;
                }
                $results[$row['index']] = ['output' => $row['output'], 'error' => $error, 'ms' => $row['ms'], 'mb' => $row['mb'] ?? null];
            }
        }

        if (! $timedOut && $results === [] && $inputs !== []) {
            throw new \RuntimeException('Sandbox failed to start: '.mb_substr($process->getErrorOutput(), 0, 500));
        }

        // The tests after the one that hung or crashed never ran
        $missing = fn ($error) => ['output' => '', 'error' => $error, 'ms' => null, 'mb' => null];
        $stopped = count($results);

        return array_map(fn ($index) => $results[$index] ?? $missing(match (true) {
            $index > $stopped => self::NOT_RUN,
            $timedOut => self::OUT_OF_TIME,
            default => 'The program crashed',
        }), array_keys($inputs));
    }

    /** Hide every variable (keys, passwords) from the process, keeping what Windows needs to start it. */
    private function emptyEnvironment(): array
    {
        $names = array_keys(getenv() + $_ENV + $_SERVER);

        return ['SystemRoot' => getenv('SystemRoot') ?: false] + array_fill_keys($names, false);
    }
}
