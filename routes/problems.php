<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\Problems\ProblemController;
use App\Http\Controllers\Problems\ReviewController;
use App\Http\Controllers\Submissions\SubmissionController;

// Outside the problems/ prefix so it cannot clash with a problem handle
Route::get('problem-search', [ProblemController::class, 'search'])->middleware('auth')->name('problems.search');

Route::middleware('auth')->group(function () {
    Route::post('reviews/{problem}', [ReviewController::class, 'store'])->name('reviews.store');
    Route::delete('reviews/{problem}', [ReviewController::class, 'destroy'])->name('reviews.destroy');
});

Route::prefix('problems')->group(function () {
    Route::get('/', [ProblemController::class, 'index'])->name('problems.index');               // list all problems
    Route::post('/create', [ProblemController::class, 'store'])->middleware(['auth', 'throttle:10,1'])->name('problems.store');              // handle form submission
    Route::get('/create', [ProblemController::class, 'create'])->middleware('auth')->name('problems.create');       // form to add new problem
    Route::get('/{problem}', [ProblemController::class, 'show'])->name('problems.show');        // show problem details
    // not used yet
    Route::get('/{problem}/submissions', [SubmissionController::class, 'index_by_problem'])->middleware('auth')->name('problem.submissions');
    Route::post('/{problem}/submissions/create', [SubmissionController::class, 'store'])->middleware(['auth', 'throttle:20,1'])->name('submissions.store');
    Route::get('/{problem}/submissions/create', [SubmissionController::class, 'create'])->middleware('auth')->name('submissions.create');
});
