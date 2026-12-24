<?php

use App\Http\Controllers\Groups\CommunityController;
use App\Http\Controllers\Groups\GroupController;
use App\Http\Controllers\Groups\GroupEventController;
use App\Http\Controllers\Groups\GroupManageController;
use App\Http\Controllers\Groups\GroupMemberController;
use App\Http\Controllers\Groups\GroupPostController;
use Illuminate\Support\Facades\Route;

/*
| Who may open what is said here with "can:" and explained in App\Policies\GroupPolicy.
| tests/Feature/CommunityRolesTest.php asks every one of these routes as every role.
*/

// Open to visitors who are not signed in
Route::get('communities', [CommunityController::class, 'index'])->name('communities.index');
Route::middleware('can:viewPage,group')->group(function () {
    Route::get('c/{group:slug}', [CommunityController::class, 'show'])->name('communities.show');
    Route::get('c/{group:slug}/logo', [CommunityController::class, 'logo'])->name('communities.logo');
    Route::get('c/{group:slug}/join', [CommunityController::class, 'join'])->middleware('auth')->name('communities.join');
});

Route::middleware('auth')->group(function () {
    Route::get('groups', fn () => to_route('communities.index'))->name('groups.index');
    Route::get('groups/create', [GroupController::class, 'create'])->name('groups.create');
    Route::post('groups', [GroupController::class, 'store'])->middleware('throttle:20,1')->name('groups.store');
    Route::patch('groups/{group}/toggle-status', [GroupController::class, 'toggleStatus'])
        ->middleware('can_authority:manage_groups')->name('groups.toggle_status');
    Route::delete('groups/{group}/leave', [GroupMemberController::class, 'leave'])->name('groups.leave');

    Route::middleware('can:viewPage,group')->group(function () {
        Route::get('groups/{group}', [GroupController::class, 'show'])->name('groups.show');
        Route::post('groups/{group}/join', [GroupMemberController::class, 'join'])->middleware('throttle:20,1')->name('groups.join');
    });

    Route::middleware('can:participate,group')->scopeBindings()->group(function () {
        Route::post('groups/{group}/posts', [GroupPostController::class, 'store'])->middleware('throttle:20,1')->name('groups.posts.store');
        Route::post('groups/{group}/items', [GroupMemberController::class, 'share'])->name('groups.items.store');
    });
    // People take back what is their own, also after they left. Coaches remove anything, and the staff of the site any post.
    Route::delete('groups/{group}/items/{type}/{id}', [GroupMemberController::class, 'unshare'])->whereNumber('id')->name('groups.items.destroy');
    Route::delete('groups/{group}/posts/{post}', [GroupPostController::class, 'destroy'])->scopeBindings()->name('groups.posts.destroy');

    Route::middleware('can:coach,group')->scopeBindings()->group(function () {
        Route::get('groups/{group}/manage', [GroupManageController::class, 'overview'])->name('groups.manage');
        Route::get('groups/{group}/manage/requests', [GroupManageController::class, 'requests'])->name('groups.requests');
        Route::post('groups/{group}/manage/requests', [GroupManageController::class, 'accept'])->name('groups.requests.accept');
        Route::delete('groups/{group}/manage/requests/{user}', [GroupManageController::class, 'refuse'])->withoutScopedBindings()->name('groups.requests.refuse');
        Route::patch('groups/{group}/posts/{post}/pin', [GroupPostController::class, 'pin'])->name('groups.posts.pin');
        Route::resource('groups.events', GroupEventController::class)->except(['index', 'show']);
    });
    // After "create" above, which would be read as the id of an event
    Route::get('groups/{group}/events/{event}', [GroupEventController::class, 'show'])
        ->middleware('can:read,group')->scopeBindings()->name('groups.events.show');

    Route::middleware('can:administer,group')->group(function () {
        Route::get('groups/{group}/manage/people', [GroupManageController::class, 'people'])->name('groups.people');
        Route::post('groups/{group}/invite', [GroupMemberController::class, 'invite'])->middleware('throttle:30,1')->name('groups.invite');
        Route::patch('groups/{group}/members/{user}', [GroupMemberController::class, 'update'])->name('groups.members.update');
        Route::delete('groups/{group}/members/{user}', [GroupMemberController::class, 'destroy'])->name('groups.members.destroy');
        Route::get('groups/{group}/edit', [GroupController::class, 'edit'])->name('groups.edit');
        Route::put('groups/{group}', [GroupController::class, 'update'])->name('groups.update');
    });
    Route::delete('groups/{group}', [GroupController::class, 'destroy'])->middleware('can:own,group')->name('groups.destroy');
});
