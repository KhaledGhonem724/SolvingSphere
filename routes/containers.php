<?php

use App\Http\Controllers\Containers\MyListController;
use App\Http\Controllers\Containers\RecommendationController;
use App\Http\Controllers\Containers\RoadmapController;
use App\Http\Controllers\Containers\SheetController;
use App\Http\Controllers\Containers\TopicController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/sheet', [SheetController::class, 'index'])->name('sheet.index');
    Route::get('/sheet/create', [SheetController::class, 'create'])->name('sheet.create');
    Route::post('/sheet', [SheetController::class, 'store'])->name('sheet.store');
    Route::get('/sheet/{id}', [SheetController::class, 'show'])->name('sheet.show');

    // The page of the sheet has the adding now; old links still work
    Route::redirect('/sheet/{sheet}/add-problem', '/sheet/{sheet}');

    Route::get('/sheet-picker', [SheetController::class, 'pick'])->name('sheet.pick');
    Route::get('/sheet/{sheet}/problems', [SheetController::class, 'problems'])->name('sheet.problems');
    Route::put('/sheet/{sheet}', [SheetController::class, 'update'])->name('sheet.update');
    Route::put('/sheet/{sheet}/order', [SheetController::class, 'arrange'])->name('sheet.arrange');
    Route::put('/sheet/{sheet}/note', [SheetController::class, 'note'])->name('sheet.note');
    Route::post('/sheet/{sheet}/copy', [SheetController::class, 'copy'])->middleware('throttle:20,1')->name('sheet.copy');
    Route::post('/sheet/{sheet}', [SheetController::class, 'post'])->name('sheet.post');
    Route::delete('/sheet/{sheet}', [SheetController::class, 'destroy'])
        ->middleware(['auth'])
        ->name('sheet.destroy');
});

// The user's sheets and topics, from any page that shows problems
Route::prefix('my-lists')->middleware('auth')->name('lists.')->group(function () {
    Route::get('/', [MyListController::class, 'index'])->name('index');
    Route::post('/', [MyListController::class, 'store'])->middleware('throttle:20,1')->name('store');
    Route::put('topic/{id}/link', [MyListController::class, 'link'])->whereNumber('id')->name('link');

    Route::prefix('{type}/{id}')->where(['type' => 'sheet|topic', 'id' => '[0-9]+'])->group(function () {
        Route::post('/', [MyListController::class, 'add'])->name('add');
        Route::delete('/', [MyListController::class, 'remove'])->name('remove');
        Route::post('restore', [MyListController::class, 'restore'])->name('restore');
        Route::post('paste', [MyListController::class, 'paste'])->middleware('throttle:40,1')->name('paste');
    });
});

// The mark that the staff put on a good sheet, topic or roadmap
Route::put('/recommended/{type}/{id}', RecommendationController::class)->where(['type' => 'sheet|topic|roadmap', 'id' => '[0-9]+'])
    ->middleware(['auth', 'can_authority:manage_containers'])->name('lists.recommend');

// Public sheet viewer
Route::get('/sheet/shared/{token}', [SheetController::class, 'shared'])->name('sheet.shared');

Route::middleware('auth')->group(function () {
    // 🔹 Topics List
    Route::get('/topics', [TopicController::class, 'index'])->name('topics.index');

    // 🔹 Create Topic Form
    Route::get('/topics/create', [TopicController::class, 'create'])->name('topics.create');

    // 🔹 Store New Topic
    Route::post('/topics', [TopicController::class, 'store'])->name('topics.store');

    // 🔹 Show Topic by ID
    Route::get('/topics/{id}', [TopicController::class, 'show'])->name('topics.show');

    Route::redirect('/topics/{topic}/add-problem', '/topics/{topic}');

    // What the owner changes on the page of the topic
    Route::put('/topics/{topic}', [TopicController::class, 'update'])->name('topics.update');
    Route::put('/topics/{topic}/lesson', [TopicController::class, 'lesson'])->name('topics.lesson');
    Route::put('/topics/{topic}/resources', [TopicController::class, 'resources'])->name('topics.resources');
    Route::put('/topics/{topic}/order', [TopicController::class, 'arrange'])->name('topics.arrange');

    // 🔹 Load full topic (if needed for post functionality)
    Route::post('/topics/{topic}', [TopicController::class, 'post'])->name('topics.post');

    // 🔹 Delete Topic
    Route::delete('/topics/{topic}', [TopicController::class, 'destroy'])->name('topics.destroy');
});

// 🔸 Public Viewer (optional)
Route::get('/topics/shared/{token}', [TopicController::class, 'shared'])->name('topics.shared');

// 🛣️ Roadmaps (Requires Auth)
// 🔹 Roadmaps Routes
Route::middleware('auth')->group(function () {
    Route::get('/roadmaps', [RoadmapController::class, 'index'])->name('roadmaps.index');
    Route::get('/roadmaps/create', [RoadmapController::class, 'create'])->name('roadmaps.create');
    Route::post('/roadmaps', [RoadmapController::class, 'store'])->name('roadmaps.store');

    Route::get('/roadmaps/{id}', [RoadmapController::class, 'show'])->name('roadmaps.show');

    Route::put('/roadmaps/{roadmap}', [RoadmapController::class, 'update'])->name('roadmaps.update');

    // Its stations, changed on the page of the roadmap
    Route::get('/topic-picker', [TopicController::class, 'pick'])->name('topics.pick');
    Route::post('/roadmaps/{roadmap}/topics', [RoadmapController::class, 'addTopic'])->name('roadmaps.topics.add');
    Route::put('/roadmaps/{roadmap}/order', [RoadmapController::class, 'arrange'])->name('roadmaps.arrange');
    Route::delete('/roadmaps/{roadmap}/topics/{topic}', [RoadmapController::class, 'removeTopic'])->name('roadmaps.topics.remove');

    // Walking it
    Route::post('/roadmaps/{roadmap}/start', [RoadmapController::class, 'start'])->name('roadmaps.start');
    Route::delete('/roadmaps/{roadmap}/start', [RoadmapController::class, 'leave'])->name('roadmaps.leave');
    Route::put('/roadmaps/{roadmap}/topics/{topic}/done', [RoadmapController::class, 'done'])->name('roadmaps.topics.done');

    // 🔹 Delete Roadmap
    Route::delete('/roadmaps/{roadmap}', [RoadmapController::class, 'destroy'])->name('roadmaps.destroy');
});

// 🔹 Public Roadmap View
Route::get('/roadmaps/shared/{token}', [RoadmapController::class, 'shared'])->name('roadmaps.shared');
