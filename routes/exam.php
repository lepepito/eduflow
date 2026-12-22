<?php

use App\Http\Controllers\Exam\AttemptController;
use Illuminate\Support\Facades\Route;

/*
| Début et ouverture d'une copie. Ensuite, la page n'utilise plus que les adresses de `exam-links.php`.
*/
Route::middleware(['auth', 'role:learner'])->prefix('exam')->name('exam.')->controller(AttemptController::class)->group(function () {
    Route::post('evaluations/{evaluation}/attempts', 'start')->name('start');
    Route::get('attempts/{attempt}', 'show')->name('show');
});
