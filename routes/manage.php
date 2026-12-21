<?php

use Illuminate\Support\Facades\Route;

foreach (['manage', 'proctor', 'admin'] as $s) {
    Route::get($s, fn () => 'todo')->name("$s.dashboard");
}
