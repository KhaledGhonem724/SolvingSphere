<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Everyone listens only to their own channel
Broadcast::channel('user.{handle}', fn (User $user, string $handle) => $user->user_handle === $handle);
