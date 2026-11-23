<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\Log;

/**
 * Fires a deck event without letting the websocket server take the request
 * down with it.
 *
 * The events broadcast immediately rather than through a queue, so a Reverb
 * that is not running raises a connection error inline. `deck:serve` only
 * starts Reverb when it is given --with-reverb, so that is the normal case:
 * pressing a key must still work, it just will not tell anyone else.
 */
final class Broadcasts
{
    public static function quietly(object $event): void
    {
        try {
            event($event);
        } catch (BroadcastException $e) {
            Log::debug('Deck broadcast skipped: '.$e->getMessage());
        }
    }
}
