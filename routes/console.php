<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Live state
|--------------------------------------------------------------------------
|
| Needs `php artisan schedule:work`, which `deck:serve --with-reverb` starts
| alongside Reverb. Two seconds keeps the acceptance target of "within ~3s"
| while spawning one short osascript per tick.
|
*/

Schedule::command('deck:poll-state')->everyTwoSeconds()->withoutOverlapping();
