<?php

namespace App\Services\Arena;

use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * Keeps a compiler started while a queue worker lives, because to start it takes more than all the rest. It only compiles: each
 * program then runs in a new process of its own. sandbox/compile-cpp.mjs and the JudgeCompiler of Java and C# in sandbox/languages
 * say what keeps programs apart. Each of them needs a class of its own here, of which there is one object.
 */
abstract class WarmCompiler
{
    /** Then it is started again, so that nothing can grow in it for ever. */
    private const PROGRAMS = 200;

    /** How many programs it remembers. The generator and the checker of a problem run again and again. */
    private const KEPT = 6;

    private const JSON = JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES;

    private ?Process $process = null;

    private ?InputStream $input = null;

    private string $said = '';

    private int $done = 0;

    /** @var array<string, string> */
    private array $kept = [];

    /**
     * @param  array<string, mixed>  $program  What the compiler gets, with an id
     * @param  list<string>  $command  Starts it
     * @param  array<string, string|false>  $environment
     * @return string The program for WebAssembly, in base64
     *
     * @throws CompileError
     */
    public function compile(array $program, array $command, array $environment, float $seconds): string
    {
        $key = md5(json_encode($program, self::JSON));
        if (! isset($this->kept[$key])) {
            $this->kept = array_slice($this->kept, 1 - self::KEPT, null, true) + [$key => $this->ask($program, $command, $environment, $seconds)];
        }

        return $this->kept[$key];
    }

    private function ask(array $program, array $command, array $environment, float $seconds): string
    {
        $isNew = ! $this->process?->isRunning() || $this->done >= self::PROGRAMS;
        if ($isNew) {
            $this->start($command, $environment);
        }
        $this->done++;
        // What was asked before can have no reader any more, and its answer must never be taken for this one
        $id = Str::random(16);
        $this->input->write(json_encode(['id' => $id] + $program, self::JSON)."\n");

        $end = microtime(true) + $seconds;
        while (($answer = $this->answer($id)) === null) {
            if (! $this->process->isRunning() && ($answer = $this->answer($id)) === null) {
                $complaint = mb_substr($this->process->getErrorOutput(), 0, 500);
                $this->stop();
                // It had nothing to do for long and ended just now
                if (! $isNew) {
                    return $this->ask($program, $command, $environment, $seconds);
                }

                throw new RuntimeException("The compiler stopped: {$complaint}");
            }
            if ($answer !== null) {
                break;
            }
            if (microtime(true) > $end) {
                $this->stop();

                throw new CompileError('Compiling this code takes too long.');
            }
            usleep(1000);
        }

        if (isset($answer['compile_error'])) {
            throw new CompileError($answer['compile_error']);
        }

        return $answer['wasm'] ?? throw new RuntimeException('The compiler failed: '.($answer['failed'] ?? 'no answer'));
    }

    /** What it said to one question, when that is there. */
    private function answer(string $id): ?array
    {
        $this->said .= $this->process->getIncrementalOutput();
        $this->process->clearOutput();
        while (($end = strpos($this->said, "\n")) !== false) {
            $answer = json_decode(substr($this->said, 0, $end), true);
            $this->said = substr($this->said, $end + 1);
            if (($answer['id'] ?? null) === $id) {
                return $answer;
            }
        }

        return null;
    }

    private function start(array $command, array $environment): void
    {
        $this->stop();
        $this->input = new InputStream;
        $this->process = new Process($command, base_path(), $environment, $this->input, null);
        $this->process->start();
        $this->done = 0;
        $this->said = '';
    }

    private function stop(): void
    {
        $this->input?->close();
        $this->process?->stop(0);
        $this->process = $this->input = null;
    }

    public function __destruct()
    {
        $this->stop();
    }
}
