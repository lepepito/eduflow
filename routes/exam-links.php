<?php

use App\Http\Controllers\Exam\AttemptController;
use Illuminate\Support\Facades\Route;

/*
| Pendant l'épreuve (C3, C4, C5), la page n'appelle que ces adresses, signées et remises à l'ouverture de la copie.
| La signature donne le droit d'écrire dans cette copie, et dans elle seule. Deux avantages :
|   une session expirée n'interrompt personne ;
|   une sauvegarde ne relit ni session, ni compte, ni rôle : le serveur en tient moitié plus.
*/
Route::middleware(['signed:relative', 'throttle:exam'])->prefix('exam/attempts/{attempt}')->whereNumber('attempt')->name('exam.')->controller(AttemptController::class)->group(function () {
    Route::put('answers', 'save')->name('save');
    Route::post('incidents', 'incident')->name('incident');
    Route::post('files', 'file')->name('file');
    Route::post('submit', 'submit')->name('submit');
});
