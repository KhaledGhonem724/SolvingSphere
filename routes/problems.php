<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\Problems\ProblemController;
use App\Http\Controllers\Problems\ReviewController;
use App\Http\Controllers\Problems\SourceController;
use App\Http\Controllers\Submissions\SubmissionController;

// Outside the problems/ prefix so it cannot clash with a problem handle
Route::get('problem-search', [ProblemController::class, 'search'])->middleware('auth')->name('problems.search');
Route::get('problem-picker', [ProblemController::class, 'pick'])->middleware('auth')->name('problems.pick');
Route::get('problem-tags', fn () => \App\Models\Tag::has('problems')->orderBy('name')->get(['id', 'name']))->middleware('auth')->name('problems.tags');

Route::middleware('auth')->group(function () {
    Route::post('reviews/{problem}', [ReviewController::class, 'store'])->name('reviews.store');
    Route::delete('reviews/{problem}', [ReviewController::class, 'destroy'])->name('reviews.destroy');
});

// Problems on other sites
Route::prefix('sources')->middleware('auth')->name('sources.')->group(function () {
    Route::get('/', [SourceController::class, 'index'])->name('index');
    Route::get('browser', [SourceController::class, 'browser'])->name('browser');
    Route::post('browser', [SourceController::class, 'receive'])->middleware('throttle:20,1')->name('receive');
    Route::post('accounts', [SourceController::class, 'link'])->middleware('throttle:6,1')->name('link');
    Route::delete('accounts/{website}', [SourceController::class, 'unlink'])->name('unlink');
    Route::post('{external}/add', [SourceController::class, 'store'])->middleware('throttle:30,1')->name('add');
    Route::put('{external}/solve', [SourceController::class, 'solve'])->name('solve');
    Route::delete('{external}/solve', [SourceController::class, 'unsolve'])->name('unsolve');
});

Route::prefix('problems')->group(function () {
    Route::get('/', [ProblemController::class, 'index'])->name('problems.index');               // list all problems
    Route::post('/create', [ProblemController::class, 'store'])->middleware(['auth', 'throttle:10,1'])->name('problems.store');              // handle form submission
    Route::get('/create', fn () => to_route('sources.index'))->middleware('auth')->name('problems.create');
    Route::get('/{problem}', [ProblemController::class, 'show'])->name('problems.show');        // show problem details
    Route::post('/{problem}/text', [ProblemController::class, 'complete'])->middleware(['auth', 'throttle:10,1'])->name('problems.text');
    // not used yet
    Route::get('/{problem}/submissions', [SubmissionController::class, 'index_by_problem'])->middleware('auth')->name('problem.submissions');
    Route::post('/{problem}/submissions/create', [SubmissionController::class, 'store'])->middleware(['auth', 'throttle:20,1'])->name('submissions.store');
    Route::post('/{problem}/run', [SubmissionController::class, 'run'])->middleware(['auth', 'throttle:20,1'])->name('problems.run');
    Route::get('/{problem}/run/{run}', [SubmissionController::class, 'ran'])->middleware('auth')->whereUuid('run')->name('problems.ran');
    Route::get('/{problem}/submissions/create', [SubmissionController::class, 'create'])->middleware('auth')->name('submissions.create');
});
