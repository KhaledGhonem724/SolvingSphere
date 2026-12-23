<?php

use App\Http\Controllers\Chat\ChatController;
use App\Http\Middleware\TrackUserActivity;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('chat', [ChatController::class, 'index'])->name('chat.index');
    Route::post('chat', [ChatController::class, 'start'])->middleware('throttle:20,1')->name('chat.start');
    Route::post('groups/{group}/chat', [ChatController::class, 'group'])->name('chat.group');

    // Open pages ask for these by themselves, which does not mean the user is there
    Route::withoutMiddleware(TrackUserActivity::class)->group(function () {
        Route::get('chat/unread', [ChatController::class, 'unread'])->name('chat.unread');
        Route::get('chat/{conversation}/messages', [ChatController::class, 'messages'])->name('chat.messages');
        Route::post('chat/{conversation}/read', [ChatController::class, 'read'])->name('chat.read');
    });

    Route::get('chat/{conversation}', [ChatController::class, 'show'])->name('chat.show');
    Route::post('chat/{conversation}/messages', [ChatController::class, 'send'])->middleware('throttle:40,1')->name('chat.send');
    Route::delete('chat-messages/{message}', [ChatController::class, 'remove'])->name('chat.remove');

    Route::post('block/{user}', [ChatController::class, 'block'])->name('block');
    Route::delete('block/{user}', [ChatController::class, 'unblock'])->name('unblock');
});
