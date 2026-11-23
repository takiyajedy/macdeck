<?php

declare(strict_types=1);

use App\Http\Controllers\DeckController;
use App\Http\Controllers\EditController;
use App\Http\Controllers\RunButtonController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DeckController::class, 'index'])->name('deck');
Route::get('/edit', [EditController::class, 'index'])->name('edit');

// Pressing a key on the deck, and "Test on Mac" from the edit panel.
Route::post('/buttons/{button}/run', RunButtonController::class)->name('buttons.run');
Route::post('/buttons/{button}/test', RunButtonController::class)->name('buttons.test');
