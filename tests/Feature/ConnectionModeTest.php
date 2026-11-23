<?php

declare(strict_types=1);

use App\Models\Button;
use App\Models\PairedDevice;
use App\Services\Pairing;
use Illuminate\Support\Facades\Process;

use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withServerVariables;

beforeEach(function () {
    Process::preventStrayProcesses();
    Process::fake([
        '*scutil*' => Process::result(output: "Test Mac\n"),
        '*' => Process::result(output: "42,false\n"),
    ]);
});

function usbMode(): void
{
    config(['deck.mode' => 'usb']);
}

function lanMode(): void
{
    config(['deck.mode' => 'lan']);
}

/*
|--------------------------------------------------------------------------
| USB mode — section 7
|--------------------------------------------------------------------------
*/

it('answers on the allowed hosts in usb mode', function (string $url) {
    usbMode();

    get($url)->assertOk();
})->with([
    'http://localhost/',
    'http://127.0.0.1/',
    'http://macdeck.test/',
    'http://LOCALHOST/',
    'http://localhost:8000/',
]);

it('refuses a foreign host in usb mode', function (string $url) {
    usbMode();

    get($url)->assertForbidden();
})->with([
    'http://evil.example.com/',
    'http://macdeck.test.evil.com/',
    'http://deck.local/',
    'http://192.168.1.10:8000/',
]);

it('refuses a non-loopback peer in usb mode', function () {
    usbMode();

    withServerVariables(['REMOTE_ADDR' => '192.168.1.42']);

    get('http://localhost/')->assertForbidden();
});

it('allows any host in lan mode', function () {
    lanMode();
    withServerVariables(['REMOTE_ADDR' => '192.168.1.42']);

    // Not forbidden — the LAN guard is pairing, not the host header.
    get('http://192.168.1.10:8000/')->assertRedirect(route('pair.show'));
});

it('sends the pair screen to the deck in usb mode', function () {
    usbMode();

    get('/pair')->assertRedirect(route('deck'));
    post('/pair', ['pin' => '1234'])->assertRedirect(route('deck'));
});

/*
|--------------------------------------------------------------------------
| LAN mode — pairing
|--------------------------------------------------------------------------
*/

it('redirects an unpaired device to the pair screen', function (string $path) {
    lanMode();

    get($path)->assertRedirect(route('pair.show'));
})->with(['/', '/edit']);

it('refuses to run a key for an unpaired device', function () {
    lanMode();
    $button = Button::factory()->create();

    $this->postJson(route('buttons.run', $button))->assertStatus(401);

    Process::assertNothingRan();
});

it('shows the pair screen itself without pairing', function () {
    lanMode();

    get('/pair')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Pair')->where('paired', false));
});

it('pairs with the right pin and lets the device in', function () {
    lanMode();
    $pin = app(Pairing::class)->newPin();

    $response = post('/pair', ['pin' => $pin, 'remember' => true, 'name' => 'Mi Pad 5']);

    $response->assertRedirect(route('pair.show'))->assertCookie(Pairing::COOKIE);

    $device = PairedDevice::sole();
    expect($device->name)->toBe('Mi Pad 5');

    $token = $response->getCookie(Pairing::COOKIE)->getValue();
    expect($device->token_hash)->toBe(hash('sha256', $token));

    $this->withCookie(Pairing::COOKIE, $token)->get('/')->assertOk();
});

it('shows the paired state once the cookie is set', function () {
    lanMode();
    ['token' => $token] = PairedDevice::pair('Mi Pad 5');

    $this->withCookie(Pairing::COOKIE, $token)
        ->get('/pair')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('paired', true));
});

it('sets a session cookie when the tablet is not remembered', function () {
    lanMode();
    $pin = app(Pairing::class)->newPin();

    $response = post('/pair', ['pin' => $pin, 'remember' => false]);

    expect($response->getCookie(Pairing::COOKIE)->getExpiresTime())->toBe(0);
});

it('rejects a wrong pin', function () {
    lanMode();
    app(Pairing::class)->newPin();

    post('/pair', ['pin' => '0000', 'remember' => true])
        ->assertRedirect()
        ->assertSessionHasErrors('pin');

    expect(PairedDevice::count())->toBe(0);
});

it('throws the pin away after five wrong tries', function () {
    lanMode();
    $pairing = app(Pairing::class);
    $pin = $pairing->newPin();

    foreach (range(1, Pairing::MAX_ATTEMPTS - 1) as $attempt) {
        expect($pairing->check('0000'))->toBeFalse()
            ->and($pairing->attemptsLeft())->toBe(Pairing::MAX_ATTEMPTS - $attempt)
            ->and($pairing->hasPin())->toBeTrue();
    }

    expect($pairing->check('0000'))->toBeFalse()
        ->and($pairing->hasPin())->toBeFalse()
        // Even the right PIN no longer works.
        ->and($pairing->check($pin))->toBeFalse();
});

it('rate limits the pair endpoint', function () {
    lanMode();
    app(Pairing::class)->newPin();

    foreach (range(1, 5) as $i) {
        post('/pair', ['pin' => '0000']);
    }

    post('/pair', ['pin' => '0000'])->assertStatus(429);
});

it('keeps a paired device across a restart', function () {
    lanMode();
    ['token' => $token] = PairedDevice::pair('Mi Pad 5');

    // A restart drops the PIN from memory but not the device row.
    app(Pairing::class)->forgetPin();

    $this->withCookie(Pairing::COOKIE, $token)->get('/')->assertOk();
});

it('refuses a revoked device', function () {
    lanMode();
    ['device' => $device, 'token' => $token] = PairedDevice::pair('Mi Pad 5');

    $device->delete();

    $this->withCookie(Pairing::COOKIE, $token)
        ->get('/')
        ->assertRedirect(route('pair.show'));
});

it('records when a paired device was last seen', function () {
    lanMode();
    ['device' => $device, 'token' => $token] = PairedDevice::pair('Mi Pad 5');
    $device->forceFill(['last_seen_at' => now()->subDay()])->saveQuietly();

    $this->withCookie(Pairing::COOKIE, $token)->get('/')->assertOk();

    expect($device->fresh()->last_seen_at->isToday())->toBeTrue();
});

it('only accepts four digits', function (string $pin) {
    lanMode();
    app(Pairing::class)->newPin();

    post('/pair', ['pin' => $pin])->assertSessionHasErrors('pin');
})->with(['', '123', '12345', 'abcd', '12 3']);
