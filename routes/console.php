<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\BadgeSeeder;
use Database\Seeders\RoleAndAuthoritySeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;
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
