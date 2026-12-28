<?php

namespace App\Services\Arena;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Throwable;

/** Each program has a process of its own, which starts from a picture of the memory of Python: see sandbox/picture-python.mjs. */
class PythonSandbox extends Sandbox
{
    protected const RUNNER = 'run-python.mjs';

    /** Not tried again by the same worker, because each try takes seconds. */
    private static bool $cannot = false;

    protected function prepare(string $code): array
    {
        return ['code' => $code, 'picture' => $this->picture()];
    }

    protected function folders(): array
    {
        return [...parent::folders(), self::folder()];
    }

    /** Only the picture is here, because programs run in a process that can read it. */
    private static function folder(): string
    {
        return storage_path('app/private/python');
    }

    /** It is made again after an update of Python. Without it everything works too, but slower. */
    private function picture(): ?string
    {
        $made = json_decode(file_get_contents(base_path('node_modules/pyodide/package.json')), true)['version']
            .'-'.substr(md5(md5_file(base_path('sandbox/python.mjs')).md5_file(base_path('sandbox/picture-python.mjs'))), 0, 12);
        $file = self::folder()."/{$made}.bin";

        if (! is_file($file) && ! self::$cannot) {
            self::$cannot = ! rescue(fn () => $this->make($file), false);
        }

        return is_file($file) ? $file : null;
    }

    private function make(string $file): bool
    {
        File::ensureDirectoryExists(self::folder());
        $process = new Process([
            $this->node(), '--permission', ...array_map(fn ($folder) => '--allow-fs-read='.$folder.DIRECTORY_SEPARATOR, parent::folders()),
            '--allow-fs-read='.base_path('package.json'), base_path('sandbox/picture-python.mjs'),
        ], base_path(), $this->emptyEnvironment(), timeout: 60);
        // Under another name until it is whole: more than one worker can come here at the same time
        $part = $file.'.'.Str::random(8);
        $out = fopen($part, 'wb');
        try {
            $process->disableOutput()->mustRun(function ($type, $data) use ($out) {
                if ($type === Process::OUT) {
                    fwrite($out, $data);
                }
            });
        } catch (Throwable $e) {
            fclose($out);
            File::delete($part);

            throw $e;
        }
        fclose($out);
        if (! is_file($file)) {
            rename($part, $file);
            // Those of older versions, and what a worker that was stopped left behind
            File::delete(array_filter(File::glob(self::folder().'/*'), fn ($old) => filemtime($old) < time() - 3600));
        } else {
            File::delete($part);
        }

        return true;
    }
}
