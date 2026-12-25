<?php

use App\Http\Controllers\Arena\PromptArenaController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('arena')->name('arena.')->group(function () {
    Route::get('/', [PromptArenaController::class, 'index'])->name('index');
    Route::get('/{problem}', [PromptArenaController::class, 'show'])->name('show');
    Route::post('/{problem}/attempts', [PromptArenaController::class, 'store'])->middleware('throttle:10,1')->name('attempts.store');
});
