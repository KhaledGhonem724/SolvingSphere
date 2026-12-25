<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

/** Writes the whole database to one file, while the site is used. */
class Backup
{
    /** Files kept. The oldest go first. */
    public const KEPT = 14;

    /** @return string the path of the new file */
    public function make(): string
    {
        $folder = storage_path('app/backups');
        File::ensureDirectoryExists($folder);
        $isSqlite = DB::getDriverName() === 'sqlite';
        $file = $folder.'/'.now()->format('Y-m-d_His').($isSqlite ? '.sqlite' : '.sql');

        try {
            $isSqlite ? DB::statement('VACUUM INTO ?', [$file]) : $this->dump($file);
            if (! is_file($file) || filesize($file) === 0) {
                throw new RuntimeException('The backup is empty.');
            }
        } catch (\Throwable $e) {
            File::delete($file); // A part of a backup looks like a backup
            throw $e;
        }

        foreach (array_slice(array_reverse(self::files()), self::KEPT) as $old) {
            File::delete($old);
        }

        return $file;
    }

    /** @return list<string> the oldest first */
    public static function files(): array
    {
        return array_values(array_filter(glob(storage_path('app/backups').'/*') ?: [], fn ($file) => preg_match('/\d{4}-\d\d-\d\d_\d{6}\.(sqlite|sql)$/', $file)));
    }

    private function dump(string $file): void
    {
        $settings = DB::connection()->getConfig();
        $process = new Process([
            config('database.mysqldump'), '--single-transaction', '--quick', '--no-tablespaces', '--default-character-set=utf8mb4', "--result-file={$file}",
            '--host='.$settings['host'], '--port='.$settings['port'], '--user='.$settings['username'], $settings['database'],
        ], env: ['MYSQL_PWD' => (string) $settings['password']]); // Other programs can read the words of a command
        $process->setTimeout(600)->mustRun();
    }
}
