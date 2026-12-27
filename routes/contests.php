<?php

use App\Http\Controllers\Contests\AfterContestController;
use App\Http\Controllers\Contests\ChampionshipController;
use App\Http\Controllers\Contests\RegistrationController;
use App\Http\Controllers\Contests\SiteContestController;
use App\Http\Controllers\Contests\TrialController;
use App\Http\Controllers\Contests\TrialManageController;
use App\Http\Controllers\Groups\ContestController;
use App\Http\Controllers\Groups\ContestQuestionController;
use App\Models\GroupEvent;
use Illuminate\Support\Facades\Route;

/*
| Contests of the whole site. They have the same pages as those of a community, which are in groups.php: here everybody
| may look, people register to play, and the staff who may "manage_contests" does what coaches do there.
*/

Route::get('contests', [SiteContestController::class, 'index'])->name('contests.index');

Route::middleware(['auth', 'can_authority:manage_contests'])->group(function () {
    Route::resource('championships', ChampionshipController::class)->except(['index', 'show']);
    Route::resource('contests', SiteContestController::class)->except(['index', 'show'])->parameters(['contests' => 'event']);
    Route::post('contests/{event}/reveal', [ContestController::class, 'reveal'])->name('contests.reveal');
    Route::post('contests/{event}/announcements', [ContestQuestionController::class, 'announce'])->name('contests.announce');
    Route::patch('contests/{event}/questions/{question}', [ContestQuestionController::class, 'answer'])->scopeBindings()->name('contests.answer');
    Route::controller(AfterContestController::class)->prefix('contests/{event}')->name('contests.')->group(function () {
        Route::put('explanations/{problem}', 'explain')->scopeBindings()->name('explain');
        Route::get('similar', 'similar')->name('similar');
        Route::get('similar/{first}/{second}', 'pair')->name('similar.pair');
        Route::patch('submissions/{submission}', 'void')->name('void');
    });
});

// After "create" above, which would be read as the id of a contest
Route::get('championships/{championship}', [ChampionshipController::class, 'show'])->name('championships.show');
Route::get('contests/{event}', [ContestController::class, 'show'])->name('contests.show');

Route::prefix('contests/{event}')->middleware('auth')->scopeBindings()->name('contests.')->group(function () {
    // Visitors sign in here and come back to the contest, also with the code of a team
    Route::get('register', fn (GroupEvent $event) => redirect("/contests/{$event->id}".(request()->filled('code') ? '?'.http_build_query(['code' => (string) request()->string('code')]) : '')))->name('register');

    Route::controller(ContestController::class)->group(function () {
        Route::get('problems/{problem}', 'problem')->withoutScopedBindings()->name('problem');
        Route::get('scoreboard', 'scoreboard')->name('scoreboard');
        Route::get('screen', 'screen')->name('screen');
        Route::get('submissions', 'submissions')->name('submissions');
    });
    Route::get('explanations', [AfterContestController::class, 'explanations'])->name('explanations');
    Route::get('questions', [ContestQuestionController::class, 'index'])->name('questions');
    Route::post('questions', [ContestQuestionController::class, 'ask'])->middleware('throttle:10,1')->name('ask');

    Route::controller(RegistrationController::class)->middleware('throttle:30,1')->group(function () {
        Route::post('entry', 'store')->name('entry.store');
        Route::put('entry', 'enter')->name('entry.enter');
        Route::post('entry/join', 'join')->name('entry.join');
        Route::delete('entry/{entry}', 'withdraw')->name('entry.withdraw');
        Route::delete('entry/{entry}/players/{player}', 'leave')->name('entry.leave');
    });
});

// The secret trial, also of a contest of a community. The controllers check who may open it, and nobody else is told
Route::middleware('auth')->group(function () {
    Route::controller(TrialManageController::class)->prefix('contest-trials/{event}')->scopeBindings()->name('trials.manage.')->group(function () {
        Route::get('', 'index')->name('index');
        Route::post('', 'store')->middleware('throttle:30,1')->name('store');
        Route::delete('{trial}', 'destroy')->name('destroy');
    });
    Route::controller(TrialController::class)->prefix('trials/{trial}')->name('trials.')->group(function () {
        Route::get('', 'show')->name('show');
        Route::post('start', 'start')->name('start');
        Route::get('problems/{handle}', 'problem')->name('problem');
        Route::post('problems/{handle}', 'send')->middleware('throttle:20,1')->name('send');
        Route::put('problems/{handle}/note', 'note')->name('note');
        Route::post('problems/{handle}/run', 'run')->middleware('throttle:20,1')->name('run');
        Route::get('problems/{handle}/run/{run}', 'ran')->name('ran');
    });
});
