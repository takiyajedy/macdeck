<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\DeckMode;
use App\Services\DeckNetwork;
use App\Services\Pairing;
use Illuminate\Console\Command;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\Process;

/**
 * Starts the deck server bound for the current mode.
 *
 * Run this from Terminal, not Herd: macOS grants Accessibility and Automation
 * to the app that launched the PHP process.
 *
 * @see MAC_DECK_PLAN.md sections 11, 15 and 16
 */
class DeckServe extends Command
{
    protected $signature = 'deck:serve {--with-reverb : Also start Reverb and the state poller, so the deck updates live}';

    protected $description = 'Serve the deck on the host the current DECK_MODE needs';

    public function handle(DeckNetwork $network, Pairing $pairing): int
    {
        $mode = DeckMode::current();
        $port = (int) config('deck.port');

        $this->newLine();

        $mode === DeckMode::Usb
            ? $this->announceUsb($network, $port)
            : $this->announceLan($network, $pairing, $port);

        $live = $this->option('with-reverb') ? $this->startLiveState($mode) : [];

        try {
            return $this->call('serve', [
                '--host' => $mode->bindHost(),
                '--port' => $port,
                // Without this, PHP_CLI_SERVER_WORKERS is ignored and a single
                // slow action blocks every other key.
                '--no-reload' => true,
            ]);
        } finally {
            foreach ($live as $process) {
                // stop() is only on the concrete class; signal() is on the contract.
                if ($process->running()) {
                    $process->signal(defined('SIGTERM') ? SIGTERM : 15);
                }
            }
        }
    }

    private function announceUsb(DeckNetwork $network, int $port): void
    {
        $this->components->info("USB mode — open http://localhost:{$port} on the tablet");

        if ($network->adbPath() === null) {
            $this->components->warn('adb was not found. Install it with `brew install android-platform-tools`.');

            return;
        }

        $devices = $network->adbDevices();

        if ($devices === []) {
            $this->components->warn('No tablet over USB. Check the cable is data-capable, then run ./deck-usb.sh');

            return;
        }

        foreach ($devices as $serial => $state) {
            if ($state === 'unauthorized') {
                $this->components->warn("Tablet {$serial} is unauthorized — accept the USB debugging prompt on it.");
            }
        }

        if (! $network->hasReverse($port)) {
            $this->components->warn("No adb reverse for port {$port}. Start ./deck-usb.sh in another tab.");
        }
    }

    private function announceLan(DeckNetwork $network, Pairing $pairing, int $port): void
    {
        $ip = $network->lanIp();
        $pin = $pairing->newPin();

        $ip === null
            ? $this->components->warn("LAN mode — no LAN address found; the Mac may be offline. Serving on port {$port}.")
            : $this->components->info("LAN mode — open http://{$ip}:{$port} on the tablet");

        $this->newLine();
        $this->line('  <fg=black;bg=bright-green> PIN '.implode(' ', str_split($pin)).' </>');
        $this->line('  Good for '.config('deck.pin_ttl_minutes').' minutes. New one: php artisan deck:pin');
        $this->newLine();
    }

    /**
     * Reverb carries the updates and the scheduler produces them; one without
     * the other leaves the deck looking live but never changing.
     *
     * @return list<InvokedProcess>
     */
    private function startLiveState(DeckMode $mode): array
    {
        if (! $this->getApplication()?->has('reverb:start')) {
            $this->components->warn('Reverb is not installed — starting without live state.');

            return [];
        }

        $port = (int) config('deck.reverb_port');

        $this->components->info("Reverb on {$mode->bindHost()}:{$port}, polling the Mac every 2s");

        return [
            $this->background(['reverb:start', '--host='.$mode->bindHost(), '--port='.$port]),
            $this->background(['schedule:work']),
        ];
    }

    /** @param  list<string>  $arguments */
    private function background(array $arguments): InvokedProcess
    {
        return Process::forever()->start([PHP_BINARY, base_path('artisan'), ...$arguments]);
    }
}
