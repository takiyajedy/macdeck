<?php

declare(strict_types=1);

use App\Http\Controllers\ButtonController;
use App\Http\Controllers\ButtonIconController;
use App\Http\Controllers\DeckController;
use App\Http\Controllers\EditController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PairController;
use App\Http\Controllers\RunButtonController;
use Illuminate\Support\Facades\Route;

// LAN mode only; in USB mode these redirect to the deck.
Route::get('/pair', [PairController::class, 'show'])->name('pair.show');
Route::post('/pair', [PairController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('pair.store');

Route::get('/', [DeckController::class, 'index'])->name('deck');
Route::get('/edit', [EditController::class, 'index'])->name('edit');

// Pressing a key on the deck, and "Test on Mac" from the edit panel.
Route::post('/buttons/{button}/run', RunButtonController::class)->name('buttons.run');
Route::post('/buttons/{button}/test', RunButtonController::class)->name('buttons.test');

// Editing the layout.
Route::post('/pages', [PageController::class, 'store'])->name('pages.store');
Route::patch('/pages/{page}', [PageController::class, 'update'])->name('pages.update');
Route::delete('/pages/{page}', [PageController::class, 'destroy'])->name('pages.destroy');
Route::post('/pages/{page}/reorder', [ButtonController::class, 'reorder'])->name('pages.reorder');

Route::post('/buttons', [ButtonController::class, 'store'])->name('buttons.store');
Route::patch('/buttons/{button}', [ButtonController::class, 'update'])->name('buttons.update');
Route::delete('/buttons/{button}', [ButtonController::class, 'destroy'])->name('buttons.destroy');
Route::post('/buttons/{button}/icon', [ButtonIconController::class, 'store'])->name('buttons.icon');
