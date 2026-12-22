<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\BadgeSeeder;
use Database\Seeders\RoleAndAuthoritySeeder;
use Illuminate\Support\Facades\Artisan;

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
