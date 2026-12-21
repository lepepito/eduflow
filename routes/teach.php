<?php

use Illuminate\Support\Facades\Route;

Route::get('teach', fn () => 'todo')->name('teach.dashboard');
Route::get('teach/courses/{course}', fn () => 'todo')->name('teach.courses.show');
