<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Moves everything from an SQLite file to the new, empty MySQL database. The file is only read. */
class SqliteCopy
{
    /** Kept by the framework itself, and made again when missing */
    private const SKIP = ['migrations', 'cache', 'cache_locks'];

    /** @return array<string, int> The number of rows of each table */
    public function from(string $file): array
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Set DB_CONNECTION to mysql first.');
        }
        if (! is_file($file)) {
            throw new RuntimeException("There is no file {$file}.");
        }
        config(['database.connections.sqlite_copy' => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'busy_timeout' => 5000]]);
        $old = DB::connection('sqlite_copy');

        try {
            // One transaction there, so that what the site writes meanwhile is either all here or not at all
            return $old->transaction(fn () => Schema::withoutForeignKeyConstraints(fn () => DB::transaction(fn () => $this->copy($old))));
        } finally {
            DB::purge('sqlite_copy');
        }
    }

    private function copy($old): array
    {
        $ran = fn ($connection) => $connection->table('migrations')->orderBy('migration')->pluck('migration')->all();
        if ($ran($old) !== $ran(DB::connection())) {
            throw new RuntimeException('The two databases are not on the same version. Run "php artisan migrate" on both first.');
        }
        // MySQL does not check the links of rows that come in while its checks are off
        if ($old->select('pragma foreign_key_check')) {
            throw new RuntimeException('The file has rows that point to rows which no longer exist.');
        }

        $tables = array_values(array_diff(
            array_column($old->select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name"), 'name'),
            self::SKIP,
        ));
        foreach ($tables as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException("The new database already has rows in \"{$table}\". Nothing was copied.");
            }
        }

        $counts = [];
        foreach ($tables as $table) {
            $old->table($table)->orderBy('rowid')->chunk(500, fn ($rows) => DB::table($table)->insert($rows->map(fn ($row) => (array) $row)->all()));
            $counts[$table] = $old->table($table)->count();
            if (DB::table($table)->count() !== $counts[$table]) {
                throw new RuntimeException("Not all rows of \"{$table}\" arrived. Nothing was copied.");
            }
        }

        return $counts;
    }
}
