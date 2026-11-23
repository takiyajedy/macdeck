<?php

declare(strict_types=1);

use App\Models\PairedDevice;
use App\Services\DeckNetwork;
use App\Services\Pairing;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;

use function Pest\Laravel\artisan;

beforeEach(function () {
    Process::preventStrayProcesses();
});

/**
 * Fake handlers are matched in the order they were registered, so a catch-all
 * registered first would swallow every narrower pattern. Each test builds its
 * whole handler list in one call, with '*' last.
 */
function fakeProcesses(array $handlers = []): void
{
    Process::fake($handlers + ['*' => Process::result()]);
}

/**
 * Replace the framework's `serve` so deck:serve can be driven without actually
 * binding a port, and capture the options it was handed. The stub repeats the
 * real signature, otherwise the options would be rejected as unknown.
 */
function captureServe(): object
{
    $captured = new stdClass;
    $captured->options = null;

    Artisan::command('serve {--host=} {--port=} {--tries=} {--no-reload}', function () use ($captured) {
        $captured->options = $this->options();

        return 0;
    });

    return $captured;
}

/*
|--------------------------------------------------------------------------
| deck:serve
|--------------------------------------------------------------------------
*/

it('binds usb mode to loopback only', function () {
    config(['deck.mode' => 'usb']);
    fakeProcesses();
    $serve = captureServe();

    artisan('deck:serve')
        ->expectsOutputToContain('USB mode — open http://localhost:8000 on the tablet')
        ->assertSuccessful();

    expect($serve->options['host'])->toBe('127.0.0.1')
        ->and((int) $serve->options['port'])->toBe(8000)
        // Without --no-reload, PHP_CLI_SERVER_WORKERS is ignored.
        ->and($serve->options['no-reload'])->toBeTrue();
});

it('binds lan mode to every interface and prints a pin', function () {
    config(['deck.mode' => 'lan']);
    fakeProcesses(['*ipconfig*' => Process::result(output: "192.168.1.23\n")]);
    $serve = captureServe();

    artisan('deck:serve')
        ->expectsOutputToContain('LAN mode — open http://192.168.1.23:8000 on the tablet')
        ->assertSuccessful();

    expect($serve->options['host'])->toBe('0.0.0.0')
        ->and(app(Pairing::class)->hasPin())->toBeTrue();
});

it('warns when the usb bridge is not up', function () {
    // adb nowhere to be found, whatever this machine happens to have.
    config(['deck.mode' => 'usb', 'deck.adb_paths' => []]);
    captureServe();
    fakeProcesses(['*' => Process::result(exitCode: 1)]);

    artisan('deck:serve')
        ->expectsOutputToContain('brew install android-platform-tools')
        ->assertSuccessful();
});

it('issues no pin in usb mode', function () {
    config(['deck.mode' => 'usb']);
    fakeProcesses();
    captureServe();

    artisan('deck:serve')->assertSuccessful();

    expect(app(Pairing::class)->hasPin())->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| deck:pin
|--------------------------------------------------------------------------
*/

it('issues a pin in lan mode', function () {
    config(['deck.mode' => 'lan']);

    artisan('deck:pin')->assertSuccessful();

    expect(app(Pairing::class)->hasPin())->toBeTrue();
});

it('declines to issue a pin in usb mode', function () {
    config(['deck.mode' => 'usb']);

    artisan('deck:pin')
        ->expectsOutputToContain('USB mode needs no PIN')
        ->assertSuccessful();

    expect(app(Pairing::class)->hasPin())->toBeFalse();
});

it('replaces the previous pin', function () {
    config(['deck.mode' => 'lan']);
    $pairing = app(Pairing::class);

    $first = $pairing->newPin();
    $pairing->check('0000');

    artisan('deck:pin')->assertSuccessful();

    // A fresh PIN also resets the attempt counter.
    expect($pairing->attemptsLeft())->toBe(Pairing::MAX_ATTEMPTS)
        ->and($pairing->check($first))->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| deck:unpair
|--------------------------------------------------------------------------
*/

it('lists paired devices when given nothing', function () {
    PairedDevice::pair('Mi Pad 5');

    artisan('deck:unpair')->expectsOutputToContain('Mi Pad 5')->assertSuccessful();

    expect(PairedDevice::count())->toBe(1);
});

it('revokes one device', function () {
    ['device' => $keep] = PairedDevice::pair('Mi Pad 5');
    ['device' => $drop] = PairedDevice::pair('Old tablet');

    artisan("deck:unpair {$drop->id}")->assertSuccessful();

    expect(PairedDevice::pluck('id')->all())->toBe([$keep->id]);
});

it('revokes every device', function () {
    PairedDevice::pair('Mi Pad 5');
    PairedDevice::pair('Old tablet');

    artisan('deck:unpair --all')->assertSuccessful();

    expect(PairedDevice::count())->toBe(0);
});

it('fails on an unknown device id', function () {
    artisan('deck:unpair 999')->assertFailed();
});

/*
|--------------------------------------------------------------------------
| DeckNetwork
|--------------------------------------------------------------------------
*/

it('finds the lan address, falling back to the second interface', function () {
    fakeProcesses([
        '*en0*' => Process::result(exitCode: 1),
        '*en1*' => Process::result(output: "10.0.0.7\n"),
    ]);

    expect(app(DeckNetwork::class)->lanIp())->toBe('10.0.0.7');
});

it('reports no lan address when nothing answers', function () {
    fakeProcesses(['*' => Process::result(exitCode: 1)]);

    expect(app(DeckNetwork::class)->lanIp())->toBeNull();
});

it('ignores junk from ipconfig', function () {
    fakeProcesses(['*' => Process::result(output: "not an address\n")]);

    expect(app(DeckNetwork::class)->lanIp())->toBeNull();
});

it('reads adb device states', function () {
    // adbPath() insists the path is really executable, so point it at one.
    config(['deck.adb_paths' => []]);
    fakeProcesses([
        '*which*' => Process::result(output: "/bin/echo\n"),
        '*devices*' => Process::result(
            output: "List of devices attached\nabc123\tdevice\nxyz789\tunauthorized\n",
        ),
    ]);

    expect(app(DeckNetwork::class)->adbDevices())
        ->toBe(['abc123' => 'device', 'xyz789' => 'unauthorized']);
});

it('reports the reverse tunnel for the deck port', function () {
    config(['deck.adb_paths' => []]);
    fakeProcesses([
        '*which*' => Process::result(output: "/bin/echo\n"),
        '*reverse*' => Process::result(output: "localabstract:tcp:8000 tcp:8000\n"),
    ]);

    expect(app(DeckNetwork::class)->hasReverse(8000))->toBeTrue()
        ->and(app(DeckNetwork::class)->hasReverse(5173))->toBeFalse();
});
