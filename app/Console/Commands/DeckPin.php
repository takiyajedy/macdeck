<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\DeckMode;
use App\Services\Pairing;
use Illuminate\Console\Command;

class DeckPin extends Command
{
    protected $signature = 'deck:pin';

    protected $description = 'Issue a new pairing PIN for LAN mode';

    public function handle(Pairing $pairing): int
    {
        if (! DeckMode::current()->requiresPairing()) {
            $this->components->info('USB mode needs no PIN — the deck only answers on localhost.');
            $this->line('  Set DECK_MODE=lan in .env to pair over Wi-Fi.');

            return self::SUCCESS;
        }

        $pin = $pairing->newPin();
        $minutes = (int) config('deck.pin_ttl_minutes');

        $this->newLine();
        $this->line('  <fg=black;bg=bright-green> PIN '.implode(' ', str_split($pin)).' </>');
        $this->newLine();
        $this->line("  Good for {$minutes} minutes, or ".Pairing::MAX_ATTEMPTS.' wrong tries.');
        $this->newLine();

        return self::SUCCESS;
    }
}
