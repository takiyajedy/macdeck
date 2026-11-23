<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\DeckMode;
use App\Services\DeckNetwork;
use App\Support\ProcessEnvironment;
use App\Support\ServerRuntime;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Checks everything the deck needs before it will work, so a silent failure
 * becomes a line of text.
 *
 * @see MAC_DECK_PLAN.md section 11
 */
class DeckDoctor extends Command
{
    protected $signature = 'deck:doctor';

    protected $description = 'Check that the Mac is set up for the deck';

    private int $problems = 0;

    public function handle(
        DeckNetwork $network,
        ProcessEnvironment $environment,
        ServerRuntime $runtime,
    ): int {
        $mode = DeckMode::current();

        $this->newLine();
        $this->components->info("Mac Deck — {$mode->value} mode, binding {$mode->bindHost()}:".config('deck.port'));
        $this->newLine();

        $this->checkRunningFromTerminal($runtime);
        $this->checkOsascript($environment);
        $this->checkSystemEvents($environment);
        $this->checkShortcuts();
        $this->checkStorageLink();
        $this->checkScripts();

        $mode === DeckMode::Usb
            ? $this->checkUsb($network, $environment)
            : $this->checkLan($network);

        $this->newLine();

        $this->problems === 0
            ? $this->components->info('Everything the deck needs is in place.')
            : $this->components->warn($this->problems.' thing(s) need attention above.');

        return $this->problems === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function checkRunningFromTerminal(ServerRuntime $runtime): void
    {
        $runtime->canSendSystemEvents()
            ? $this->reportPass('Running outside php-fpm, so macOS can grant it Accessibility')
            : $this->reportFail(
                'Running under php-fpm (Herd)',
                'Keystroke, AppleScript and media keys fail there. Run deck:serve from Terminal.',
            );
    }

    private function checkOsascript(ProcessEnvironment $environment): void
    {
        $result = $this->output($environment, ['osascript', '-e', 'return 1 + 1']);

        $result !== null && trim($result) === '2'
            ? $this->reportPass('osascript works')
            : $this->reportFail('osascript did not answer', 'Without it no AppleScript, media or keystroke key can run.');
    }

    private function checkSystemEvents(ProcessEnvironment $environment): void
    {
        $result = $this->output($environment, [
            'osascript', '-e',
            'tell application "System Events" to get name of first process',
        ]);

        $result !== null
            ? $this->reportPass('System Events is reachable, so keystroke keys can run')
            : $this->reportFail(
                'System Events refused',
                'Give the app that starts deck:serve (Terminal, iTerm) Accessibility in '
                .'System Settings > Privacy & Security > Accessibility, then restart it.',
            );
    }

    private function checkShortcuts(): void
    {
        $result = Process::run(['which', 'shortcuts']);

        $result->successful()
            ? $this->reportPass('shortcuts CLI found')
            : $this->reportFail('shortcuts CLI missing', 'Shortcut keys will not run on this Mac.');
    }

    private function checkStorageLink(): void
    {
        is_link(public_path('storage')) || is_dir(public_path('storage'))
            ? $this->reportPass('public/storage is linked, so app icons are served')
            : $this->reportFail('public/storage is missing', 'Run php artisan storage:link.');
    }

    private function checkScripts(): void
    {
        $path = (string) config('deck.scripts_path');

        is_dir($path) && is_readable($path)
            ? $this->reportPass('Scripts directory readable: '.$path)
            : $this->reportFail('Scripts directory unreadable: '.$path, 'Script keys will be rejected.');
    }

    private function checkUsb(DeckNetwork $network, ProcessEnvironment $environment): void
    {
        $port = (int) config('deck.port');
        $adb = $network->adbPath();

        if ($adb === null) {
            $this->reportFail('adb not found', 'brew install android-platform-tools');

            return;
        }

        $this->reportPass("adb found at {$adb}");

        $devices = $network->adbDevices();

        if ($devices === []) {
            $this->reportFail('No tablet over USB', 'Check the cable carries data, not just power.');
        }

        foreach ($devices as $serial => $state) {
            $state === 'device'
                ? $this->reportPass("Tablet {$serial} is connected")
                : $this->reportFail(
                    "Tablet {$serial} is {$state}",
                    $state === 'unauthorized'
                        ? 'Accept the USB debugging prompt on the tablet.'
                        : 'Unplug and replug the cable.',
                );
        }

        $network->hasReverse($port)
            ? $this->reportPass("adb reverse is tunnelling tcp:{$port}")
            : $this->reportFail("No adb reverse for tcp:{$port}", 'Start ./deck-usb.sh, or run php artisan deck:install-agent.');

        $this->checkAgent($environment);
    }

    private function checkLan(DeckNetwork $network): void
    {
        $ip = $network->lanIp();

        $ip !== null
            ? $this->reportPass("LAN address {$ip} — open http://{$ip}:".config('deck.port').' on the tablet')
            : $this->reportFail('No LAN address', 'The Mac looks offline, so the tablet cannot reach it.');
    }

    private function checkAgent(ProcessEnvironment $environment): void
    {
        $path = rtrim((string) $environment->home(), '/')
            .'/Library/LaunchAgents/'.DeckInstallAgent::LABEL.'.plist';

        is_file($path)
            ? $this->reportPass('launchd agent installed, so adb reverse starts at login')
            : $this->reportNote('No launchd agent. php artisan deck:install-agent survives a reboot.');
    }

    /** @param  list<string>  $command */
    private function output(ProcessEnvironment $environment, array $command): ?string
    {
        try {
            $result = Process::env($environment->toArray())->timeout(10)->run($command);
        } catch (Throwable) {
            return null;
        }

        return $result->successful() ? $result->output() : null;
    }

    private function reportPass(string $message): void
    {
        $this->line("  <fg=green>✓</> {$message}");
    }

    private function reportNote(string $message): void
    {
        $this->line("  <fg=gray>·</> {$message}");
    }

    private function reportFail(string $message, string $fix): void
    {
        $this->problems++;
        $this->line("  <fg=red>✗</> {$message}");
        $this->line("    <fg=yellow>{$fix}</>");
    }
}
