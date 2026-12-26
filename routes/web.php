<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\Profiles\PersonalInfoController;
use App\Http\Controllers\Profiles\ProfilePageController;
use App\Http\Controllers\HackerEarthController;
use App\Http\Controllers\SearchController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;



Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');


Route::get('search', SearchController::class)->middleware('throttle:60,1')->name('search');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', HomeController::class)->name('dashboard');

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

require __DIR__.'/admins.php';
require __DIR__.'/arena.php';
require __DIR__.'/blogs.php';
require __DIR__.'/chat.php';
require __DIR__.'/contests.php';
require __DIR__.'/containers.php';
require __DIR__.'/groups.php';
require __DIR__.'/notifications.php';
require __DIR__.'/problems.php';
require __DIR__.'/kids.php';
require __DIR__.'/submissions.php';
require __DIR__.'/workshop.php';
require __DIR__.'/home.php';

