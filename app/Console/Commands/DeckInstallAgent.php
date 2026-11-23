<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\ProcessEnvironment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

/**
 * Installs the launchd agent that keeps `adb reverse` alive from login, so
 * the deck works over USB after a reboot without opening Terminal for adb.
 *
 * launchd does not expand ~ or $HOME, so the stub carries a placeholder that
 * is replaced with the project's absolute path.
 *
 * @see MAC_DECK_PLAN.md section 15
 */
class DeckInstallAgent extends Command
{
    protected $signature = 'deck:install-agent {--uninstall : Remove the agent instead}';

    protected $description = 'Start deck-usb.sh at login through launchd';

    public const LABEL = 'com.macdeck.usb';

    private string $home = '';

    public function handle(ProcessEnvironment $environment): int
    {
        $this->home = rtrim((string) $environment->home(), '/');

        return $this->option('uninstall') ? $this->uninstall() : $this->install();
    }

    private function install(): int
    {
        $script = base_path('deck-usb.sh');

        if (! is_file($script)) {
            $this->components->error("deck-usb.sh is missing from {$script}.");

            return self::FAILURE;
        }

        if (! is_executable($script)) {
            chmod($script, 0755);
        }

        $ports = implode(' ', array_unique([
            (int) config('deck.port'),
            (int) config('deck.reverb_port'),
        ]));

        $plist = str_replace(
            ['__PROJECT_PATH__', '__DECK_PORTS__'],
            [base_path(), $ports],
            (string) file_get_contents(base_path('stubs/com.macdeck.usb.plist')),
        );

        $target = $this->agentPath();

        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0755, true);
        }

        // Replacing a loaded agent needs the old one out of the way first.
        $this->unload();

        file_put_contents($target, $plist);

        $result = Process::run(['launchctl', 'load', '-w', $target]);

        if (! $result->successful()) {
            $this->components->error('launchctl load failed: '.trim($result->errorOutput()));

            return self::FAILURE;
        }

        $this->components->info('Installed '.self::LABEL.' — adb reverse now starts at login.');
        $this->line("  Agent: {$target}");
        $this->line('  Ports: '.$ports);
        $this->line('  Log:   /tmp/macdeck-usb.log');
        $this->newLine();
        $this->line('  Laravel itself still needs <fg=yellow>php artisan deck:serve</> in Terminal,');
        $this->line('  so macOS can grant Accessibility to the app that started it.');

        return self::SUCCESS;
    }

    private function uninstall(): int
    {
        $target = $this->agentPath();

        if (! is_file($target)) {
            $this->components->info('No agent installed.');

            return self::SUCCESS;
        }

        $this->unload();
        unlink($target);

        $this->components->info('Removed '.self::LABEL.'.');

        return self::SUCCESS;
    }

    private function unload(): void
    {
        $target = $this->agentPath();

        if (is_file($target)) {
            Process::run(['launchctl', 'unload', '-w', $target]);
        }
    }

    public function agentPath(): string
    {
        return $this->home.'/Library/LaunchAgents/'.self::LABEL.'.plist';
    }
}
