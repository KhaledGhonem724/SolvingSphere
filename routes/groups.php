<?php

use App\Http\Controllers\Groups\GroupController;
use App\Http\Controllers\Groups\GroupEventController;
use App\Http\Controllers\Groups\GroupMemberController;
use App\Http\Controllers\Groups\GroupPostController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::resource('groups', GroupController::class);
    Route::patch('groups/{group}/toggle-status', [GroupController::class, 'toggleStatus'])
        ->middleware('can_authority:manage_groups')->name('groups.toggle_status');

    Route::post('groups/{group}/join', [GroupMemberController::class, 'join'])->name('groups.join');
    Route::delete('groups/{group}/leave', [GroupMemberController::class, 'leave'])->name('groups.leave');
    Route::post('groups/{group}/invite', [GroupMemberController::class, 'invite'])->middleware('throttle:30,1')->name('groups.invite');
    Route::patch('groups/{group}/members/{user}', [GroupMemberController::class, 'update'])->name('groups.members.update');
    Route::delete('groups/{group}/members/{user}', [GroupMemberController::class, 'destroy'])->name('groups.members.destroy');
    Route::scopeBindings()->group(function () {
        Route::post('groups/{group}/posts', [GroupPostController::class, 'store'])->middleware('throttle:20,1')->name('groups.posts.store');
        Route::patch('groups/{group}/posts/{post}/pin', [GroupPostController::class, 'pin'])->name('groups.posts.pin');
        Route::delete('groups/{group}/posts/{post}', [GroupPostController::class, 'destroy'])->name('groups.posts.destroy');
        Route::resource('groups.events', GroupEventController::class)->except('index');
    });
    Route::post('groups/{group}/items', [GroupMemberController::class, 'share'])->name('groups.items.store');
    Route::delete('groups/{group}/items/{type}/{id}', [GroupMemberController::class, 'unshare'])->whereNumber('id')->name('groups.items.destroy');
});
