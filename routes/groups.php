<?php

use App\Http\Controllers\Groups\GroupController;
use App\Http\Controllers\Groups\GroupMemberController;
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
    Route::post('groups/{group}/items', [GroupMemberController::class, 'share'])->name('groups.items.store');
    Route::delete('groups/{group}/items/{type}/{id}', [GroupMemberController::class, 'unshare'])->whereNumber('id')->name('groups.items.destroy');
});
