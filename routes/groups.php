<?php

use App\Http\Controllers\Contests\AfterContestController;
use App\Http\Controllers\Groups\CommunityController;
use App\Http\Controllers\Groups\ContestController;
use App\Http\Controllers\Groups\ContestQuestionController;
use App\Http\Controllers\Groups\GroupController;
use App\Http\Controllers\Groups\GroupEventController;
use App\Http\Controllers\Groups\GroupManageController;
use App\Http\Controllers\Groups\GroupMemberController;
use App\Http\Controllers\Groups\GroupPostController;
use App\Http\Controllers\Groups\TeamController;
use App\Http\Controllers\Groups\TrainingController;
use App\Http\Controllers\Groups\TrainingManageController;
use App\Http\Controllers\Groups\TrainingWeekController;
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
        Route::post('groups/{group}/trainings/{training}/enroll', [TrainingController::class, 'enroll'])->middleware('throttle:20,1')->name('groups.trainings.enroll');
        Route::delete('groups/{group}/trainings/{training}/enroll', [TrainingController::class, 'leave'])->name('groups.trainings.leave');

        // Who may change a team, its captain or a coach, is checked in the controller
        Route::controller(TeamController::class)->prefix('groups/{group}')->group(function () {
            Route::put('seeking', 'seek')->name('groups.seeking');
            Route::post('teams', 'store')->middleware('throttle:20,1')->name('groups.teams.store');
            Route::patch('teams/{team}', 'update')->name('groups.teams.update');
            Route::delete('teams/{team}', 'destroy')->name('groups.teams.destroy');
            Route::post('teams/{team}/members', 'invite')->middleware('throttle:30,1')->name('groups.teams.invite');
            Route::post('teams/{team}/accept', 'accept')->name('groups.teams.accept');
            Route::delete('teams/{team}/members/{member}', 'remove')->name('groups.teams.remove');
        });
        Route::put('groups/{group}/events/{event}/entry', [ContestController::class, 'enter'])->name('groups.contest.enter');
        Route::delete('groups/{group}/events/{event}/entry/{entry}', [ContestController::class, 'withdraw'])->name('groups.contest.withdraw');
        Route::post('groups/{group}/events/{event}/questions', [ContestQuestionController::class, 'ask'])->middleware('throttle:10,1')->name('groups.contest.ask');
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
        Route::post('groups/{group}/events/{event}/reveal', [ContestController::class, 'reveal'])->name('groups.contest.reveal');
        Route::post('groups/{group}/events/{event}/announcements', [ContestQuestionController::class, 'announce'])->name('groups.contest.announce');
        Route::patch('groups/{group}/events/{event}/questions/{question}', [ContestQuestionController::class, 'answer'])->name('groups.contest.answer');
        Route::controller(AfterContestController::class)->prefix('groups/{group}/events/{event}')->name('groups.contest.')->group(function () {
            Route::put('explanations/{problem}', 'explain')->name('explain');
            Route::get('similar', 'similar')->name('similar');
            Route::get('similar/{first}/{second}', 'pair')->withoutScopedBindings()->name('similar.pair');
            Route::patch('submissions/{submission}', 'void')->withoutScopedBindings()->name('void');
        });
        Route::prefix('groups/{group}/manage/trainings')->name('groups.trainings.')->group(function () {
            Route::controller(TrainingManageController::class)->group(function () {
                Route::get('', 'index')->name('index');
                Route::post('', 'store')->middleware('throttle:20,1')->name('store');
                Route::get('create', 'create')->name('create');
                Route::get('{training}', 'students')->name('students');
                Route::get('{training}/edit', 'edit')->name('edit');
                Route::put('{training}', 'update')->name('update');
                Route::delete('{training}', 'destroy')->name('destroy');
                Route::post('{training}/students', 'add')->name('students.add');
                Route::delete('{training}/students', 'remove')->name('students.remove');
                Route::post('{training}/finish', 'finish')->name('students.finish');
                Route::post('{training}/message', 'message')->middleware('throttle:10,1')->name('students.message');
            });
            Route::controller(TrainingWeekController::class)->prefix('{training}/weeks')->group(function () {
                Route::get('', 'index')->name('weeks');
                Route::post('', 'store')->name('weeks.store');
                Route::get('create', 'create')->name('weeks.create');
                Route::get('{week}/edit', 'edit')->name('weeks.edit');
                Route::put('{week}', 'update')->name('weeks.update');
                Route::delete('{week}', 'destroy')->name('weeks.destroy');
                Route::get('{week}/attendance', 'attendance')->name('weeks.attendance');
                Route::put('{week}/attendance', 'mark')->name('weeks.mark');
            });
        });
    });
    // After "create" above, which would be read as the id of an event
    Route::get('groups/{group}/events/{event}', [GroupEventController::class, 'show'])
        ->middleware('can:read,group')->scopeBindings()->name('groups.events.show');
    Route::prefix('groups/{group}/events/{event}')->middleware('can:read,group')->scopeBindings()->name('groups.contest.')->group(function () {
        Route::get('problems/{problem}', [ContestController::class, 'problem'])->name('problem');
        Route::get('scoreboard', [ContestController::class, 'scoreboard'])->name('scoreboard');
        Route::get('screen', [ContestController::class, 'screen'])->name('screen');
        Route::get('submissions', [ContestController::class, 'submissions'])->name('submissions');
        Route::get('explanations', [AfterContestController::class, 'explanations'])->name('explanations');
        Route::get('questions', [ContestQuestionController::class, 'index'])->name('questions');
    });
    Route::get('groups/{group}/trainings/{training}', [TrainingController::class, 'show'])
        ->middleware('can:read,group')->scopeBindings()->name('groups.trainings.show');
    Route::get('trainings', [TrainingController::class, 'index'])->name('trainings.index');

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
