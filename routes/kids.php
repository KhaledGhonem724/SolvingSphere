<?php

use App\Http\Controllers\Kids\ChildController;
use App\Http\Controllers\Kids\KidsController;
use App\Http\Middleware\EnsureChild;
use Illuminate\Support\Facades\Route;

// For parents
Route::prefix('children')->middleware('auth')->name('children.')->group(function () {
    Route::get('/', [ChildController::class, 'index'])->name('index');
    Route::post('/', [ChildController::class, 'store'])->middleware('throttle:10,1')->name('store');
    Route::put('{child}', [ChildController::class, 'update'])->name('update');
    Route::delete('{child}', [ChildController::class, 'destroy'])->name('destroy');
    Route::post('{child}/play', [ChildController::class, 'play'])->name('play');
});

// For children. A child who is signed in can open only addresses that start with "kids".
Route::prefix('kids')->name('kids.')->group(function () {
    Route::get('login', [KidsController::class, 'login'])->name('login');
    Route::post('login', [KidsController::class, 'enter'])->name('enter');
    Route::middleware(EnsureChild::class)->group(function () {
        Route::get('/', [KidsController::class, 'home'])->name('home');
        Route::get('me', [KidsController::class, 'me'])->name('me');
        Route::put('me', [KidsController::class, 'dress'])->name('dress');
        Route::post('leave', [KidsController::class, 'leave'])->name('leave');
        Route::get('play/{level}', [KidsController::class, 'play'])->name('play');
        Route::post('play/{level}', [KidsController::class, 'solve'])->name('solve');
    });
});
