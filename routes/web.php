<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');
Route::get('verify/{token}', fn () => 'todo')->name('certificates.verify');
Route::get('learn', fn () => 'todo')->name('learn.dashboard');
Route::get('learn/grades', fn () => 'todo')->name('learn.grades');
Route::get('learn/certificates', fn () => 'todo')->name('learn.certificates');
Route::get('learn/courses/{course}', fn () => 'todo')->name('learn.courses.show');
Route::get('checkout/{order}/simulated', fn () => 'todo')->name('checkout.simulated');
Route::get('dashboard', fn () => 'todo')->name('dashboard');

require __DIR__.'/settings.php';
