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

    /** How many times the limit of a problem a program gets. */
    public const TIME_FACTOR = 5;

    /** The memory that the language takes for itself, in megabytes. Python alone takes 30. */
    public const LEAST_MEMORY = 64;

    /** The runner in the sandbox folder. */
    protected const RUNNER = '';

    /** More options for Node. */
    protected const OPTIONS = [];

    /** The runtime of the language makes JavaScript functions from text. */
    protected const MAKES_FUNCTIONS = false;

    /** Whether what it needs is on this computer. */
    public static function isReady(): bool
    {
        return true;
    }

    /** What the runner needs to know about the code. Compiles it, for a language that needs that. */
    protected function prepare(string $code): array
    {
        return ['code' => $code];
    }

    protected function node(): string
    {
        // Found here because the process itself gets no PATH
        return (new ExecutableFinder)->find($node = config('services.arena_sandbox.node'), $node);
    }

    /** @return list<string> Options for Node */
    protected function options(int $megabytes): array
    {
        return static::MAKES_FUNCTIONS ? static::OPTIONS : ['--disallow-code-generation-from-strings', ...static::OPTIONS];
    }

    /** @return list<string> The only folders that the process can read */
    protected function folders(): array
    {
        return [base_path('node_modules'), base_path('sandbox')];
    }

    /** Seconds until the program must have started, for a runner that also compiles. */
    protected function startTime(): ?float
    {
        return null;
    }

    /**
     * @param  list<string>  $inputs
     * @param  float  $seconds  For each input
     * @param  int  $megabytes  For the program with its language, at any moment
     * @param  ?callable(int, array): bool  $see  Gets each result when it is there, by reference, so it can drop an output that
     *                                            nobody needs any more. When it returns false, the inputs that are left do not run.
     * @return list<array{output: string, error: ?string, ms: ?int, mb: ?int}> One result per input, in order.
     *
     * @throws CompileError
     */
    public function run(string $code, array $inputs, float $seconds = 10, int $megabytes = 256, ?callable $see = null): array
    {
        $prepared = $this->prepare($code);
        $process = new Process([
            $this->node(),
            '--permission',
            ...$this->options($megabytes),
            ...array_map(fn ($folder) => '--allow-fs-read='.$folder.DIRECTORY_SEPARATOR, $this->folders()),
            '--allow-fs-read='.base_path('package.json'),
            base_path('sandbox/'.static::RUNNER),
        ], base_path(), $this->emptyEnvironment());

        $process->setInput(json_encode($prepared + ['inputs' => $inputs, 'megabytes' => $megabytes], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        $process->setTimeout(config('services.arena_sandbox.timeout'));
        $process->setIdleTimeout($this->startTime());

        $timedOut = $started = $enough = false;
        $results = [];
        $complaint = '';
        $rest = [];
        $read = function (string $line) use ($seconds, $see, &$results, &$enough) {
            $row = json_decode($line, true);
            if (isset($row['compile_error'])) {
                throw new CompileError($row['compile_error']);
            }
            if (is_array($row) && isset($row['index'], $row['output'])) {
                $error = $row['error'];
                if ($error !== null && preg_match('/^MemoryError|out of memory|^OutOfMemory|^java\.lang\.OutOfMemory|std::bad_alloc/', $error)) {
                    $error = self::OUT_OF_MEMORY;
                }
                if ($row['ms'] > $seconds * 1000) {
                    $error = self::OUT_OF_TIME;
                }
                $result = ['output' => $row['output'], 'error' => $error, 'ms' => $row['ms'], 'mb' => $row['mb'] ?? null];
                $enough = $see !== null && ! $see($row['index'], $result);
                $results[$row['index']] = $result;
            }
        };

        // The outputs can be big, so each line is read when it comes
        try {
            $process->start(function ($type, $data) use ($process, $seconds, $read, &$started, &$enough, &$complaint, &$rest) {
                if ($type !== Process::OUT) {
                    $complaint = substr($complaint.$data, -20000);

                    return;
                }
                // The first line says that the language has started. From here on, silence is a program that takes too long.
                if (! $started) {
                    $started = true;
                    $process->setIdleTimeout($seconds + 1);
                }
                while (! $enough && ($end = strpos($data, "\n")) !== false) {
                    $read(implode('', $rest).substr($data, 0, $end));
                    $rest = [];
                    $data = substr($data, $end + 1);
                }
                $rest[] = $data;
            });
            while ($process->isRunning()) {
                $process->checkTimeout();
                if ($enough) {
                    break;
                }
                usleep(1000);
            }
        } catch (ProcessTimedOutException) {
            $timedOut = ! $enough;
        } finally {
            $process->stop(0);
        }

        if ($timedOut && ! $started && $this->startTime() !== null) {
            throw new CompileError('Compiling this code takes too long.');
        }
        // Node stops at once when the memory of its own is full
        $full = str_contains($complaint, 'heap out of memory');
        if (! $timedOut && ! $full && $results === [] && $inputs !== []) {
            throw new \RuntimeException('Sandbox failed to start: '.mb_substr($complaint, 0, 500));
        }

        // The tests after the one that hung or crashed never ran
        $missing = fn ($error) => ['output' => '', 'error' => $error, 'ms' => null, 'mb' => null];
        $stopped = count($results);

        return array_map(fn ($index) => $results[$index] ?? $missing(match (true) {
            $enough || $index > $stopped => self::NOT_RUN,
            $timedOut => self::OUT_OF_TIME,
            $full => self::OUT_OF_MEMORY,
            default => 'The program crashed',
        }), array_keys($inputs));
    }

    /** Hide every variable (keys, passwords) from the process, keeping what Windows needs to start it. */
    protected function emptyEnvironment(): array
    {
        $names = array_keys(getenv() + $_ENV + $_SERVER);

        return ['SystemRoot' => getenv('SystemRoot') ?: false] + array_fill_keys($names, false);
    }
}
