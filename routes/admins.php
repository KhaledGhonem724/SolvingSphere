<?php

use App\Http\Controllers\Admins\AdminUserController;
use App\Http\Controllers\Admins\AnnouncementController;
use App\Http\Controllers\Admins\BadgeController;
use App\Http\Controllers\Admins\ProblemEditorController;
use App\Http\Controllers\Admins\ReportController;
use App\Http\Controllers\Admins\RoleController;
use App\Http\Controllers\Admins\StaffHomeController;
use App\Http\Controllers\Admins\StatisticsController;
use App\Http\Controllers\Admins\TaskController;
use App\Http\Controllers\Blogs\BlogController;
use App\Http\Controllers\Problems\ProblemController;
use Illuminate\Support\Facades\Route;

// Any user can send a report
Route::middleware('auth')->group(function () {
    Route::get('reports/create', [ReportController::class, 'create'])->name('public.reports.create');
    Route::post('reports/create', [ReportController::class, 'store'])->middleware('throttle:10,1')->name('public.reports.store');
});

Route::prefix('staff')->name('staff.')->middleware('auth')->group(function () {
    Route::middleware('can_authority:manage_tasks')->group(function () {
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/{report_id}', [ReportController::class, 'show'])->whereNumber('report_id')->name('reports.show');
        Route::get('reports/{report_id}/create-task', [TaskController::class, 'createFromReport'])->name('reports.create_task');
        Route::post('reports/{report_id}/mark-reviewed', [ReportController::class, 'markReviewed'])->name('reports.show.mark_reviewed');
        Route::post('reports/{report_id}/mark-ignored', [ReportController::class, 'markIgnored'])->name('reports.show.mark_ignored');

        Route::get('tasks', [TaskController::class, 'index'])->name('tasks.index');
        Route::get('tasks/create', [TaskController::class, 'create'])->name('tasks.create');
        Route::post('tasks/create', [TaskController::class, 'store'])->name('tasks.store');
        Route::get('tasks/{task_id}/edit', [TaskController::class, 'edit'])->name('tasks.edit');
        Route::put('tasks/{task_id}/edit', [TaskController::class, 'update'])->name('tasks.update');
        Route::delete('tasks/{task_id}/delete', [TaskController::class, 'destroy'])->name('tasks.destroy');
    });

    Route::middleware('can_authority:basic_admin')->group(function () {
        Route::get('/', StaffHomeController::class)->name('home');
        Route::get('tasks/{task_id}', [TaskController::class, 'show'])->whereNumber('task_id')->name('tasks.show');
        Route::post('tasks/{task_id}/update-status/{status}', [TaskController::class, 'updateStatus'])->name('tasks.update_status');
        Route::post('tasks/{task_id}/add-note', [TaskController::class, 'addAdminNote'])->name('tasks.add_admin_note');
        Route::get('authorities/{authority}/tasks', [TaskController::class, 'byAuthority'])->name('tasks.by_authority');
    });

    Route::middleware('can_authority:manage_announcements')->group(function () {
        Route::resource('announcements', AnnouncementController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    Route::middleware('can_authority:manage_badges')->group(function () {
        Route::resource('badges', BadgeController::class)->only(['index', 'store', 'destroy']);
        Route::post('badges/{badge}/give', [BadgeController::class, 'give'])->name('badges.give');
    });

    Route::get('statistics', StatisticsController::class)->middleware('can_authority:manage_statistics')->name('statistics');

    Route::middleware('can_authority:manage_problems')->group(function () {
        Route::patch('problems/{problem}/difficulty', [ProblemController::class, 'setDifficulty'])->name('problems.difficulty');
        Route::post('problems/generate-tests', [ProblemEditorController::class, 'generate'])->middleware('throttle:20,1')->name('problems.generate');
        Route::resource('problems', ProblemEditorController::class)->only(['create', 'store', 'edit', 'update', 'destroy'])
            ->middlewareFor(['store', 'update'], 'throttle:20,1');
    });

    Route::middleware('can_authority:manage_blogs')->group(function () {
        Route::get('blogs/manage', [BlogController::class, 'manage'])->name('blogs.manage');
        Route::patch('blogs/{blog}/toggle-status', [BlogController::class, 'toggleStatus'])->name('blogs.toggle_status');
    });

    Route::middleware('can_authority:manage_roles')->group(function () {
        Route::resource('roles', RoleController::class)->except('show');

        Route::get('admins', [AdminUserController::class, 'index'])->name('admins.index');
        Route::get('admins/create', [AdminUserController::class, 'create'])->name('admins.create');
        Route::post('admins', [AdminUserController::class, 'store'])->name('admins.store');
        Route::delete('admins/{user}', [AdminUserController::class, 'destroy'])->name('admins.destroy');
        Route::get('admins/promote', [AdminUserController::class, 'promoteList'])->name('admins.promote');
        Route::post('admins/promote/{user}', [AdminUserController::class, 'promote'])->name('admins.promote_user');
    });
});
