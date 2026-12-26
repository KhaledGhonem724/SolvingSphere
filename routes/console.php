<?php

use App\Models\Problem;
use App\Models\Role;
use App\Models\User;
use App\Services\Backup;
use App\Services\BeginnersPath;
use App\Services\ChampionshipSeats;
use App\Services\HackerEarthImporter;
use App\Services\Sources\CodeforcesArchive;
use App\Services\Sources\ProblemCatalog;
use App\Services\SqliteCopy;
use Database\Seeders\BadgeSeeder;
use Database\Seeders\RoleAndAuthoritySeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Sleep;
use Illuminate\Validation\Rules\Password;

Artisan::command('app:make-admin {user_handle}', function (string $user_handle) {
    $user = User::find($user_handle);
    if (! $user) {
        $this->error("There is no user called {$user_handle}.");

        return 1;
    }

    // Existing roles keep the authorities the admins gave them
    if (Role::doesntExist()) {
        $this->callSilent('db:seed', ['--class' => RoleAndAuthoritySeeder::class, '--force' => true]);
    }
    $this->callSilent('db:seed', ['--class' => BadgeSeeder::class, '--force' => true]);

    $user->update(['role_id' => Role::where('name', 'Super Admin')->valueOrFail('id'), 'status' => 'admin']);
    $this->info("{$user_handle} is now a Super Admin.");
})->purpose('Make an existing user the first Super Admin, and create the default roles and badges');

Artisan::command('app:beginners-path {user_handle}', function (BeginnersPath $path, string $user_handle) {
    $user = User::find($user_handle);
    if (! $user) {
        $this->error("There is no user called {$user_handle}.");

        return 1;
    }

    try {
        $roadmap = $path->createFor($user);
    } catch (RuntimeException $e) {
        $this->error($e->getMessage());

        return 1;
    }

    $this->info("{$roadmap->topics()->count()} stations are ready, and only {$user_handle} sees them: ".url($roadmap->urlFor($user)));
    $this->line('For somebody else to review it: '.route('roadmaps.shared', $roadmap->share_token));
})->purpose('Give a user the ready roadmap for beginners as a private draft, to review before others see it');

Artisan::command('app:set-password {user_handle}', function (string $user_handle) {
    $user = User::find($user_handle);
    if (! $user) {
        $this->error("There is no user called {$user_handle}.");

        return 1;
    }

    $password = (string) $this->secret('New password (at least 8 characters, it stays hidden)');
    $validator = Validator::make(
        ['password' => $password, 'password_confirmation' => $this->secret('Type it again')],
        ['password' => ['required', 'confirmed', Password::defaults()]],
    );
    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }

    $user->update(['password' => $password]);
    $this->info("The password of {$user_handle} was changed.");
})->purpose('Set a new password for a user from this computer');

Artisan::command('app:fetch-difficulties', function (HackerEarthImporter $importer) {
    $problems = Problem::where('website', 'HackerEarth')->whereNull('difficulty')->orderBy('id')->get(['id', 'title', 'link', 'difficulty']);
    $found = 0;

    foreach ($problems as $index => $problem) {
        if ($index > 0) {
            Sleep::for(1500)->milliseconds(); // One slow visitor, not a crawler
        }

        try {
            $difficulty = $importer->fetch($problem->link)['problem']['difficulty'];
        } catch (Exception $e) {
            $this->warn("{$problem->title}: could not be read");

            continue;
        }

        $this->line("{$problem->title}: ".($difficulty ?? 'not given'));
        if ($difficulty) {
            $problem->update(['difficulty' => $difficulty]);
            $found++;
        }
    }

    $this->info("{$found} of {$problems->count()} problems now have a difficulty.");
})->purpose('Ask HackerEarth for the difficulty of the problems that have none');

Artisan::command('app:fetch-statements', function (ProblemCatalog $catalog) {
    $problems = Problem::orderBy('id')->get()->filter(ProblemCatalog::canComplete(...))->values();
    $found = 0;

    foreach ($problems as $index => $problem) {
        if ($index > 0) {
            Sleep::for(1500)->milliseconds(); // One slow visitor, not a crawler
        }
        $found += $done = $catalog->complete($problem);
        $this->line("{$problem->title}: ".($done ? 'complete' : 'could not be read'));
    }

    $this->info("{$found} of {$problems->count()} problems now have their text here.");
})->purpose('Bring the text of the problems from other sites that were added without it');

Artisan::command('app:import-codeforces {file}', function (CodeforcesArchive $archive, string $file) {
    [$kept, $left] = $archive->import($file);
    $this->info("{$kept} problems are in the archive. {$left} were left out, because their text is not complete.");

    return $kept ? 0 : 1;
})->purpose('Fill the archive of Codeforces texts from a downloaded file (docs/codeforces-archive.md)');

Artisan::command('app:refresh-sources {website?}', function (ProblemCatalog $catalog, ?string $website = null) {
    $failed = 0;
    foreach ($website ? array_intersect(ProblemCatalog::SEARCHABLE, [$website]) : ProblemCatalog::SEARCHABLE as $website) {
        try {
            $this->info("{$website}: {$catalog->refresh($website)} problems.");
        } catch (Exception $e) {
            $this->error("{$website} could not be read: {$e->getMessage()}");
            $failed = 1;
        }
    }

    return $failed;
})->purpose('Read the names and links of the problems on Codeforces, AtCoder and HackerEarth');

Artisan::command('app:copy-from-sqlite {file}', function (SqliteCopy $copy, string $file) {
    try {
        $counts = $copy->from($file);
    } catch (RuntimeException $e) {
        $this->error($e->getMessage());

        return 1;
    }

    $this->table(['Table', 'Rows'], collect($counts)->filter()->map(fn ($count, $table) => [$table, $count])->values()->all());
    $this->info(array_sum($counts).' rows were copied.');
})->purpose('Move everything from an SQLite file to the new, empty MySQL database');

Artisan::command('app:backup', function (Backup $backup) {
    $file = $backup->make();
    $this->info(basename($file).' ('.round(filesize($file) / 1048576, 1).' MB) is in storage/app/backups.');
})->purpose('Write the whole database to a file, and keep the last '.Backup::KEPT.' files');

Schedule::command('app:refresh-sources')->weekly();
Schedule::command('app:backup')->dailyAt('04:00');
Schedule::call(fn (ChampionshipSeats $seats) => $seats->settleAll())->everyFiveMinutes()->name('championships');
