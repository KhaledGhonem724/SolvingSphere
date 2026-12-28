<?php

use App\Http\Controllers\Workshop\DraftController;
use App\Http\Controllers\Workshop\ReviewerController;
use Illuminate\Support\Facades\Route;

// Problems that are prepared in secret. The controller decides who opens and changes each one
Route::prefix('workshop')->middleware('auth')->name('workshop.')->group(function () {
    Route::get('/', [DraftController::class, 'index'])->name('index');
    Route::post('/', [DraftController::class, 'store'])->middleware('throttle:20,1')->name('store');
    Route::get('{draft}', [DraftController::class, 'show'])->whereNumber('draft')->name('show');
    Route::put('{draft}', [DraftController::class, 'update'])->name('update');
    Route::delete('{draft}', [DraftController::class, 'destroy'])->name('destroy');
    Route::post('{draft}/check', [DraftController::class, 'check'])->middleware('throttle:10,1')->name('check');
    Route::delete('{draft}/check', [DraftController::class, 'stop'])->name('stop');
    Route::get('{draft}/tests/{number}', [DraftController::class, 'test'])->whereNumber('number')->name('test');
    Route::post('{draft}/publish', [DraftController::class, 'publish'])->name('publish');
    Route::post('{draft}/reviewers', [ReviewerController::class, 'invite'])->middleware('throttle:20,1')->name('invite');
    Route::delete('{draft}/reviewers/{user}', [ReviewerController::class, 'remove'])->name('remove');
    Route::put('{draft}/review', [ReviewerController::class, 'review'])->name('review');
});
