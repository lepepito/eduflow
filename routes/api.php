<?php

use App\Http\Controllers\Api\V1\AttemptController;
use App\Http\Controllers\Api\V1\CourseController;
use App\Http\Controllers\Api\V1\LessonController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ResultController;
use App\Http\Controllers\Api\V1\TokenController;
use Illuminate\Support\Facades\Route;

/*
| API REST, version 1 (§9). Sa description OpenAPI est dans docs/openapi.json, lisible sur /api/docs.
| Un test vérifie que chaque route d'ici y est décrite.
*/
Route::name('api.')->group(function () {
    Route::get('openapi.json', fn () => response()->file(base_path('docs/openapi.json'), ['Content-Type' => 'application/json']))->name('openapi');

    Route::post('auth/token', [TokenController::class, 'store'])->middleware('throttle:login')->name('auth.token');
    Route::post('auth/refresh', [TokenController::class, 'refresh'])->middleware(['auth:sanctum', 'abilities:refresh'])->name('auth.refresh');

    Route::get('certificates/{token}', [ResultController::class, 'verify'])->middleware('throttle:verify')->name('certificates.verify');

    // Le catalogue est public, comme sur le site.
    Route::get('courses', [CourseController::class, 'index'])->name('courses.index');
    Route::get('courses/{course}', [CourseController::class, 'show'])->name('courses.show');

    Route::middleware(['auth:sanctum', 'abilities:access'])->group(function () {
        Route::delete('auth/token', [TokenController::class, 'destroy'])->name('auth.revoke');
        Route::get('me', ProfileController::class)->name('me');

        Route::middleware('role:learner')->group(function () {
            Route::get('me/enrollments', [CourseController::class, 'enrollments'])->name('enrollments.index');
            Route::post('courses/{course}/enrollment', [CourseController::class, 'enroll'])->name('enrollments.store');
            Route::delete('courses/{course}/enrollment', [CourseController::class, 'leave'])->name('enrollments.destroy');

            Route::get('courses/{course}/lessons', [LessonController::class, 'index'])->name('lessons.index');
            Route::get('courses/{course}/lessons/{key}', [LessonController::class, 'show'])->name('lessons.show');
            Route::post('courses/{course}/lessons/{key}/activity', [LessonController::class, 'activity'])->name('lessons.activity');

            Route::get('me/evaluations', [AttemptController::class, 'evaluations'])->name('evaluations.index');
            Route::post('evaluations/{evaluation}/attempts', [AttemptController::class, 'start'])->name('attempts.store');
            Route::get('attempts/{attempt}', [AttemptController::class, 'show'])->name('attempts.show');

            Route::withoutMiddleware('throttle:api')->middleware('throttle:exam')->group(function () {
                Route::put('attempts/{attempt}/answers', [AttemptController::class, 'save'])->name('attempts.answers');
                Route::post('attempts/{attempt}/incidents', [AttemptController::class, 'incident'])->name('attempts.incidents');
                Route::post('attempts/{attempt}/submission', [AttemptController::class, 'submit'])->name('attempts.submit');
            });

            Route::get('me/grades', [ResultController::class, 'grades'])->name('grades.index');
            Route::get('me/certificates', [ResultController::class, 'certificates'])->name('certificates.index');
        });

        Route::get('courses/{course}/learners', [CourseController::class, 'learners'])->middleware(['role:trainer', 'can:teach,course'])->name('courses.learners');
    });
});
