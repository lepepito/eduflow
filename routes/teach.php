<?php

use App\Http\Controllers\Trainer\AnnouncementController;
use App\Http\Controllers\Trainer\ContentController;
use App\Http\Controllers\Trainer\CourseController;
use App\Http\Controllers\Trainer\DashboardController;
use App\Http\Controllers\Trainer\EvaluationController;
use App\Http\Controllers\Trainer\GradingController;
use App\Http\Controllers\Trainer\LearnerController;
use App\Http\Controllers\Trainer\LessonController;
use App\Http\Controllers\Trainer\MediaController;
use App\Http\Controllers\Trainer\QuestionBankController;
use App\Http\Controllers\Trainer\RewardController;
use Illuminate\Support\Facades\Route;

/*
| Espace formateur. `teach` : formateurs du cours. `update` : son auteur.
*/
Route::middleware(['auth', 'role:trainer'])->prefix('teach')->name('teach.')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('courses', [CourseController::class, 'index'])->name('courses.index');
    Route::post('courses', [CourseController::class, 'store'])->name('courses.store');

    Route::prefix('courses/{course}')->group(function () {
        Route::middleware('can:update,course')->group(function () {
            Route::controller(ContentController::class)->name('content.')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::post('draft', 'draft')->name('draft');
                Route::post('publish', 'publish')->name('publish');
                Route::post('modules', 'storeModule')->name('modules.store');
                Route::put('modules/{module}', 'updateModule')->name('modules.update');
                Route::delete('modules/{module}', 'destroyModule')->name('modules.destroy');
                Route::put('order', 'reorder')->name('reorder');
            });

            Route::controller(LessonController::class)->name('lessons.')->group(function () {
                Route::post('modules/{module}/lessons', 'store')->name('store');
                Route::get('lessons/{lesson}', 'edit')->name('edit');
                Route::put('lessons/{lesson}', 'update')->name('update');
                Route::delete('lessons/{lesson}', 'destroy')->name('destroy');
            });

            Route::get('settings', [CourseController::class, 'edit'])->name('courses.edit');
            Route::put('settings', [CourseController::class, 'update'])->name('courses.update');
            Route::put('formula', [CourseController::class, 'formula'])->name('courses.formula');
            Route::put('rewards', [RewardController::class, 'update'])->name('courses.rewards');

            Route::controller(EvaluationController::class)->prefix('evaluations')->name('evaluations.')->scopeBindings()->group(function () {
                Route::get('create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('{evaluation}/edit', 'edit')->name('edit');
                Route::put('{evaluation}', 'update')->name('update');
                Route::delete('{evaluation}', 'destroy')->name('destroy');
                Route::get('{evaluation}/preview', 'preview')->name('preview');
            });
        });

        Route::middleware('can:teach,course')->group(function () {
            Route::post('announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
            Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');

            Route::controller(LearnerController::class)->prefix('learners')->name('learners.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::post('import', 'import')->name('import');
                Route::put('{enrollment}', 'move')->name('move');
                Route::delete('{enrollment}', 'destroy')->name('destroy');
                Route::post('{enrollment}/nudge', 'nudge')->name('nudge');
            });
            Route::post('groups', [LearnerController::class, 'storeGroup'])->name('groups.store');
            Route::post('codes', [LearnerController::class, 'storeCode'])->name('codes.store');
            Route::delete('codes/{code}', [LearnerController::class, 'destroyCode'])->name('codes.destroy');

            Route::controller(EvaluationController::class)->prefix('evaluations')->name('evaluations.')->scopeBindings()->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{evaluation}/results', 'results')->name('results');
                Route::post('{evaluation}/analyze', 'analyze')->name('analyze');
            });
        });
    });

    Route::controller(QuestionBankController::class)->prefix('banks')->name('banks.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');

        Route::middleware('can:update,bank')->group(function () {
            Route::get('{bank}', 'show')->name('show');
            Route::post('{bank}/questions', 'storeQuestion')->name('questions.store');
            Route::put('{bank}/questions/{question}', 'updateQuestion')->name('questions.update');
            Route::delete('{bank}/questions/{question}', 'destroyQuestion')->name('questions.destroy');
        });
    });

    Route::controller(GradingController::class)->prefix('grading')->name('grading.')->group(function () {
        Route::get('/', 'index')->name('index');

        Route::middleware('can:grade,evaluation')->group(function () {
            Route::get('{evaluation}', 'next')->name('next');
            Route::get('{evaluation}/copies/{code}', 'copy')->name('copy');
            Route::post('{evaluation}/copies/{code}', 'store')->name('store');
        });
    });

    Route::controller(MediaController::class)->name('media.')->group(function () {
        Route::post('uploads', 'start')->name('start');
        Route::put('uploads/{upload}/chunks/{index}', 'chunk')->whereNumber('index')->name('chunk');
        Route::post('uploads/{upload}/finish', 'finish')->name('finish');
        Route::post('images', 'image')->name('image');
        Route::get('library', 'index')->name('index');
        Route::get('media/{media}', 'show')->name('show');
        Route::delete('media/{media}', 'destroy')->name('destroy');
        Route::put('media/{media}', 'update')->name('update');
    });
});
