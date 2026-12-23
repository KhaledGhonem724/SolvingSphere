<?php

namespace App\Services\Arena;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/** A language with a compiler. Its tools are in a folder of their own: see docs/languages.md. */
abstract class CompiledSandbox extends Sandbox
{
    /** Seconds */
    protected const COMPILE_TIME = 20;

    /** Megabytes for a compiler that runs on this computer. */
    protected const COMPILE_MEMORY = 1500;

    /** What must be in the folder of the tools. */
    protected const NEEDS = [];

    /** The compiler says what is wrong with the code on its error stream. */
    protected const COMPLAINS_IN_ERRORS = false;

    protected const OPTIONS = ['--stack-size=480000'];

    /** The folders of the tools that the runner reads. */
    protected const READS = [];

    public static function isReady(): bool
    {
        $folder = config('services.languages.tools');

        return $folder && collect(['node/node.exe', ...static::NEEDS])->every(fn ($file) => is_file("{$folder}/{$file}"));
    }

    protected function tools(string $path = ''): string
    {
        return rtrim(config('services.languages.tools'), '/\\').($path === '' ? '' : "/{$path}");
    }

    /** A copy of Node with a big stack, for programs that call themselves very deep. */
    protected function node(): string
    {
        return $this->tools('node/node.exe');
    }

    protected function folders(): array
    {
        return [base_path('sandbox'), ...array_map($this->tools(...), static::READS)];
    }

    protected function startTime(): ?float
    {
        return self::COMPILE_TIME;
    }

    /**
     * Compiles in a new folder that is deleted at the end. The compiler runs on this computer, so the
     * command must not let the code read files, use packages or run anything while it is compiled.
     *
     * @param  array<string, string>  $files
     * @param  callable(string): array{list<string>, array<string, string>}  $command  Gets the folder, gives the command and its environment
     * @param  string  $result  The file that the compiler makes
     * @return string Its content
     */
    protected function compile(array $files, callable $command, string $result): string
    {
        $folder = strtr(sys_get_temp_dir(), '\\', '/').'/solvingsphere-'.Str::lower(Str::random(20));
        File::makeDirectory($folder);
        // Go ignores a program that is right in the folder for temporary files
        File::makeDirectory($temporary = "{$folder}/tmp");
        try {
            foreach ($files as $name => $content) {
                File::put("{$folder}/{$name}", $content);
            }
            [$line, $environment] = $command($folder);
            $process = new Process([$this->tools('limit.exe'), (string) self::COMPILE_MEMORY, ...$line], $folder, ['TEMP' => $temporary, 'TMP' => $temporary] + $environment + $this->emptyEnvironment());
            $process->setTimeout(self::COMPILE_TIME);
            try {
                $process->run();
            } catch (ProcessTimedOutException) {
                throw new CompileError('Compiling this code takes too long.');
            }
            if ($process->isSuccessful() && is_file("{$folder}/{$result}")) {
                return File::get("{$folder}/{$result}");
            }

            $said = trim($this->clean($process->getOutput() ?: (static::COMPLAINS_IN_ERRORS ? $process->getErrorOutput() : ''), $folder));
            if ($said === '') {
                throw new \RuntimeException('The compiler failed: '.mb_substr($process->getErrorOutput(), 0, 500));
            }
            throw new CompileError(mb_substr($said, 0, 4000));
        } finally {
            File::deleteDirectory($folder);
        }
    }

    /** What the compiler said, without the folder. */
    protected function clean(string $text, string $folder): string
    {
        return str_replace([$folder.'/', strtr($folder, '/', '\\').'\\'], '', mb_scrub($text));
    }
}
