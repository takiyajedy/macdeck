<?php

declare(strict_types=1);

use App\Http\Controllers\RunButtonController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

// Pressing a key on the deck, and "Test on Mac" from the edit panel.
Route::post('/buttons/{button}/run', RunButtonController::class)->name('buttons.run');
Route::post('/buttons/{button}/test', RunButtonController::class)->name('buttons.test');
