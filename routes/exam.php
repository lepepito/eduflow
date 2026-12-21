<?php

use App\Http\Controllers\Exam\AttemptController;
use Illuminate\Support\Facades\Route;

/*
| Passage d'une évaluation. La page est servie par Inertia ; le reste est du JSON,
| pour la sauvegarde continue et la file hors ligne (C3, C4, C5).
*/
Route::middleware(['auth', 'role:learner'])->prefix('exam')->name('exam.')->controller(AttemptController::class)->group(function () {
    Route::post('evaluations/{evaluation}/attempts', 'start')->name('start');
    Route::get('attempts/{attempt}', 'show')->name('show');

    Route::middleware('throttle:exam')->group(function () {
        Route::get('attempts/{attempt}/state', 'state')->name('state');
        Route::put('attempts/{attempt}/answers', 'save')->name('save');
        Route::post('attempts/{attempt}/incidents', 'incident')->name('incident');
        Route::post('attempts/{attempt}/files', 'file')->name('file');
        Route::post('attempts/{attempt}/submit', 'submit')->name('submit');
    });
});
