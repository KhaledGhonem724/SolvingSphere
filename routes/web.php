<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\Profiles\PersonalInfoController;
use App\Http\Controllers\Profiles\ProfilePageController;
use App\Http\Controllers\HackerEarthController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Models\Announcement;



Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');


Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard', [
            'announcements' => Announcement::forEveryone()->latest('id')->take(3)->get(['id', 'title', 'content', 'created_at']),
        ]);
    }
    )->name('dashboard');

    Route::get('profile', ProfilePageController::class)->name('profile');

    // Personal info settings routes
    Route::get('settings/personal-info', [PersonalInfoController::class, 'edit'])
        ->name('settings.personal-info');

    Route::patch('settings/personal-info', [PersonalInfoController::class, 'update'])
        ->name('settings.personal-info.update');

    // HackerEarth integration routes
    Route::prefix('api/hackerearth')->group(function () {
        Route::post('connect', [HackerEarthController::class, 'connect'])->name('hackerearth.connect');
        Route::post('refresh', [HackerEarthController::class, 'refresh'])->name('hackerearth.refresh');
        Route::delete('disconnect', [HackerEarthController::class, 'disconnect'])->name('hackerearth.disconnect');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

if (!function_exists('formatLastActive')) {
    function formatLastActive($dateTime)
    {
        $now = now();
        $date = $dateTime->copy();

        if ($date->isToday()) {
            return 'Today at ' . $date->format('g:i A');
        }

        if ($date->isYesterday()) {
            return 'Yesterday at ' . $date->format('g:i A');
        }

        if ($date->isSameWeek($now)) {
            return $date->format('l') . ' at ' . $date->format('g:i A');
        }

        return $date->format('M j, Y') . ' at ' . $date->format('g:i A');
    }
}



require __DIR__.'/admins.php';
require __DIR__.'/arena.php';
require __DIR__.'/blogs.php';
require __DIR__.'/containers.php';
require __DIR__.'/groups.php';
require __DIR__.'/problems.php';
require __DIR__.'/submissions.php';
require __DIR__.'/home.php';

