<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** An old database in a file, on the same version as this one. */
function oldDatabase(): string
{
    $file = tempnam(sys_get_temp_dir(), 'old');
    config(['database.connections.old' => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'foreign_key_constraints' => true]]);
    Artisan::call('migrate', ['--database' => 'old', '--force' => true]);

    return $file;
}

afterEach(function () {
    if (isset($this->file)) {
        DB::purge('old');
        unlink($this->file);
    }
});

test('the copy only goes to MySQL', function () {
    $this->artisan('app:copy-from-sqlite', ['file' => 'any.sqlite'])->expectsOutput('Set DB_CONNECTION to mysql first.')->assertFailed();
})->skip(fn () => DB::getDriverName() !== 'sqlite', 'For SQLite');

test('everything moves from the file, and only to an empty database', function () {
    $this->file = oldDatabase();
    $long = str_repeat('شرح ', 20000);
    DB::connection('old')->table('users')->insert(['user_handle' => 'first-person', 'name' => 'أول شخص', 'email' => 'first@example.com', 'password' => 'x', 'created_at' => '2026-04-24 00:30:00']);
    DB::connection('old')->table('blogs')->insert(['id' => 7, 'title' => 'One', 'content' => $long, 'owner_id' => 'first-person']);
    DB::connection('old')->table('sessions')->insert(['id' => 's', 'user_id' => 'first-person', 'payload' => '', 'last_activity' => 1]);

    $this->artisan('app:copy-from-sqlite', ['file' => $this->file])->expectsOutput('3 rows were copied.')->assertSuccessful();
    // The time as it is written: Egypt skipped this hour, so reading it as a date would give the next one
    expect(DB::table('users')->sole())->name->toBe('أول شخص')->created_at->toBe('2026-04-24 00:30:00')
        ->and(DB::table('blogs')->sole())->id->toBe(7)->content->toBe($long)
        ->and(DB::table('sessions')->value('user_id'))->toBe('first-person');

    $this->artisan('app:copy-from-sqlite', ['file' => $this->file])->assertFailed();
    expect(DB::table('blogs')->count())->toBe(1);
})->skip(fn () => DB::getDriverName() === 'sqlite', 'For MySQL');
