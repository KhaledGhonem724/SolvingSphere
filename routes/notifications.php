<?php

use App\Http\Controllers\Notifications\NotificationController;
use App\Http\Middleware\TrackUserActivity;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    // Open tabs ask for this every minute, which does not mean the user is there
    Route::get('notifications/recent', [NotificationController::class, 'recent'])
        ->withoutMiddleware(TrackUserActivity::class)->name('notifications.recent');
    Route::get('notifications/{id}/open', [NotificationController::class, 'open'])->whereUuid('id')->name('notifications.open');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read_all');

    Route::get('settings/notifications', [NotificationController::class, 'settings'])->name('notifications.settings');
    Route::put('settings/notifications', [NotificationController::class, 'updateSettings'])->name('notifications.settings.update');
});
