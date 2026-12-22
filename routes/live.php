<?php

use App\Http\Controllers\Shared\LiveRoomController;
use App\Http\Controllers\Trainer\LiveController;
use Illuminate\Support\Facades\Route;

/*
| Classes en direct (D1, D2, D3)
*/
Route::middleware(['auth', 'role:trainer'])->prefix('teach')->name('teach.live.')->controller(LiveController::class)->group(function () {
    Route::middleware('can:teach,course')->prefix('courses/{course}/live')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
    });
    Route::middleware('can:host,session')->prefix('live/{session}')->group(function () {
        Route::put('/', 'update')->name('update');
        Route::delete('/', 'destroy')->name('destroy');
        Route::get('attendance', 'attendance')->name('attendance');
        Route::get('attendance/export', 'export')->name('export');
    });
});

Route::middleware(['auth', 'can:join,session'])->prefix('live/{session}')->name('live.')->controller(LiveRoomController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::get('room', 'room')->name('room');
    Route::post('presence', 'presence')->name('presence');
    Route::post('messages', 'message')->name('message');
    Route::post('strokes', 'draw')->name('draw');
    Route::delete('strokes', 'erase')->name('erase');

    Route::middleware('can:host,session')->group(function () {
        Route::post('open', 'open')->name('open');
        Route::post('close', 'close')->name('close');
        Route::put('settings', 'settings')->name('settings');
        Route::post('recording', 'recording')->name('recording');
    });
});
