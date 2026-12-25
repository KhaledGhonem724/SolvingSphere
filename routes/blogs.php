<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

use App\Http\Controllers\Blogs\BlogController;
use App\Http\Controllers\Blogs\CommentController;
use App\Http\Controllers\Blogs\BlogReactionController;
use App\Http\Controllers\Blogs\BlogSocialController;

// Reading is public, writing needs a login. The auth group comes first so that
// blogs/create is not matched as blogs/{blog}.
Route::resource('blogs', BlogController::class)->except(['index', 'show'])->middleware('auth');
Route::resource('blogs', BlogController::class)->only(['index', 'show']);
/*
Route::get('blogs', [BlogController::class, 'index']);
Route::get('blogs/create', [BlogController::class, 'create']);
Route::post('blogs', [BlogController::class, 'store']);
Route::get('blogs/{blog}', [BlogController::class, 'show']);
Route::get('blogs/{blog}/edit', [BlogController::class, 'edit']);
Route::put('blogs/{blog}', [BlogController::class, 'update']);
Route::delete('blogs/{blog}', [BlogController::class, 'destroy']);

*/
Route::middleware('auth')->group(function () {
    Route::post('blogs/{blog}/bookmark', [BlogSocialController::class, 'bookmark'])->name('blogs.bookmark');
    Route::delete('blogs/{blog}/bookmark', [BlogSocialController::class, 'unbookmark'])->name('blogs.unbookmark');
    Route::post('follow/{user}', [BlogSocialController::class, 'follow'])->middleware('throttle:60,1')->name('follow');
    Route::delete('follow/{user}', [BlogSocialController::class, 'unfollow'])->name('unfollow');
    Route::post('comments/{comment}/accept', [BlogSocialController::class, 'accept'])->name('comments.accept');
    Route::post('markdown-preview', [BlogSocialController::class, 'preview'])->middleware('throttle:60,1')->name('markdown.preview');
});

Route::resource('comments', CommentController::class)->only(['update', 'destroy'])->middleware('auth');

Route::post('blogs/{blog}/comments', [CommentController::class, 'store'])->middleware('auth')->name('comments.store');
Route::post('/blogs/{blog}/react', [BlogReactionController::class, 'store'])->middleware('auth')->name('blogs.react');



