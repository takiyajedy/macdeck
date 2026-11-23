<?php

declare(strict_types=1);

use App\Console\Commands\DeckInstallAgent;
use App\Support\ProcessEnvironment;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

use function Pest\Laravel\artisan;

beforeEach(function () {
    Process::preventStrayProcesses();

    // A throwaway HOME, so nothing here can touch the real ~/Library.
    $this->home = sys_get_temp_dir().'/macdeck-test-'.Str::random(8);
    File::makeDirectory($this->home, 0755, true);

    $home = $this->home;
    app()->instance(ProcessEnvironment::class, new class($home) extends ProcessEnvironment
    {
        public function __construct(private readonly string $fakeHome) {}

        public function home(): ?string
        {
            return $this->fakeHome;
        }
    });
});

afterEach(function () {
    File::deleteDirectory($this->home);
});

function agentFile(string $home): string
{
    return $home.'/Library/LaunchAgents/'.DeckInstallAgent::LABEL.'.plist';
}

/*
|--------------------------------------------------------------------------
| deck:install-agent
|--------------------------------------------------------------------------
*/

it('writes a loadable agent with absolute paths', function () {
    Process::fake();

    artisan('deck:install-agent')->assertSuccessful();

    $path = agentFile($this->home);
    expect(File::exists($path))->toBeTrue();

    $plist = File::get($path);

    expect($plist)
        // launchd expands neither ~ nor $HOME, so the path has to be absolute.
        ->not->toContain('__PROJECT_PATH__')
        ->not->toContain('~')
        ->toContain(base_path().'/deck-usb.sh')
        ->toContain('<string>8000 8080</string>')
        ->toContain('/opt/homebrew/bin')
        ->and(base_path())->toStartWith('/');

    Process::assertRan(
        fn ($process) => $process->command === ['launchctl', 'load', '-w', $path],
    );
});

it('writes a plist macOS itself will accept', function () {
    Process::fake();

    artisan('deck:install-agent')->assertSuccessful();

    // plutil is the real judge of what launchd will load. Run directly rather
    // than through the faked Process facade.
    exec('/usr/bin/plutil -lint '.escapeshellarg(agentFile($this->home)).' 2>&1', $output, $status);

    expect($status)->toBe(0, implode("\n", $output));
})->skip(! is_executable('/usr/bin/plutil'), 'plutil is macOS only');

it('unloads an existing agent before replacing it', function () {
    Process::fake();
    File::makeDirectory(dirname(agentFile($this->home)), 0755, true);
    File::put(agentFile($this->home), 'old');

    artisan('deck:install-agent')->assertSuccessful();

    Process::assertRan(fn ($process) => $process->command[1] === 'unload');
    expect(File::get(agentFile($this->home)))->not->toBe('old');
});

it('removes the agent again', function () {
    Process::fake();
    artisan('deck:install-agent')->assertSuccessful();

    artisan('deck:install-agent --uninstall')->assertSuccessful();

    expect(File::exists(agentFile($this->home)))->toBeFalse();
});

it('says so when there is no agent to remove', function () {
    Process::fake();

    artisan('deck:install-agent --uninstall')
        ->expectsOutputToContain('No agent installed.')
        ->assertSuccessful();
});

it('reports a launchctl failure rather than claiming success', function () {
    Process::fake(['*' => Process::result(errorOutput: 'Load failed', exitCode: 1)]);

    artisan('deck:install-agent')->assertFailed();
});

/*
|--------------------------------------------------------------------------
| deck:doctor
|--------------------------------------------------------------------------
*/

it('passes when the Mac is set up', function () {
    config(['deck.mode' => 'usb']);
    Process::fake([
        '*1 + 1*' => Process::result(output: "2\n"),
        '*System Events*' => Process::result(output: "Finder\n"),
        '*which*' => Process::result(output: "/usr/bin/shortcuts\n"),
        '*devices*' => Process::result(output: "List of devices attached\nabc123\tdevice\n"),
        '*reverse*' => Process::result(output: "UsbFfs tcp:8000 tcp:8000\n"),
        '*' => Process::result(),
    ]);

    artisan('deck:doctor')
        ->expectsOutputToContain('osascript works')
        ->expectsOutputToContain('Everything the deck needs is in place.')
        ->assertSuccessful();
});

it('names the fix for an unauthorized tablet', function () {
    config(['deck.mode' => 'usb']);
    Process::fake([
        '*1 + 1*' => Process::result(output: "2\n"),
        '*System Events*' => Process::result(output: "Finder\n"),
        '*which*' => Process::result(output: "/usr/bin/shortcuts\n"),
        '*devices*' => Process::result(output: "List of devices attached\nabc123\tunauthorized\n"),
        '*' => Process::result(),
    ]);

    artisan('deck:doctor')
        ->expectsOutputToContain('Accept the USB debugging prompt on the tablet.')
        ->assertFailed();
});

it('names the fix when System Events refuses', function () {
    config(['deck.mode' => 'usb']);
    Process::fake([
        '*1 + 1*' => Process::result(output: "2\n"),
        '*System Events*' => Process::result(exitCode: 1),
        '*' => Process::result(),
    ]);

    artisan('deck:doctor')
        ->expectsOutputToContain('System Events refused')
        ->expectsOutputToContain('Privacy & Security')
        ->assertFailed();
});

it('reports the LAN address in lan mode', function () {
    config(['deck.mode' => 'lan']);
    Process::fake([
        '*1 + 1*' => Process::result(output: "2\n"),
        '*System Events*' => Process::result(output: "Finder\n"),
        '*which*' => Process::result(output: "/usr/bin/shortcuts\n"),
        '*ipconfig*' => Process::result(output: "192.168.1.23\n"),
        '*' => Process::result(),
    ]);

    artisan('deck:doctor')
        ->expectsOutputToContain('192.168.1.23')
        ->assertSuccessful();
});
