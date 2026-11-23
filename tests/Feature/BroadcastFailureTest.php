<?php

declare(strict_types=1);

use App\Events\ButtonsUpdated;
use App\Events\DeckStateChanged;
use App\Models\Button;
use App\Models\DeckState;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Process;

/**
 * The deck events broadcast inline rather than through a queue, and
 * `deck:serve` only starts Reverb when given --with-reverb. A websocket
 * server that is not there must therefore cost nothing: no faked dispatcher
 * here, so the real one runs and the listener below stands in for a refused
 * connection.
 */
beforeEach(function () {
    Process::preventStrayProcesses();
    Process::fake();
});

it('still changes a state when nothing is listening', function () {
    Event::listen(
        DeckStateChanged::class,
        fn () => throw new BroadcastException('nothing listening'),
    );

    DeckState::set('dnd', true);

    expect(DeckState::isOn('dnd'))->toBeTrue();
});

it('still saves and removes a key when nothing is listening', function () {
    Event::listen(
        ButtonsUpdated::class,
        fn () => throw new BroadcastException('nothing listening'),
    );

    $button = Button::factory()->create(['label' => 'Still saved']);

    expect(Button::sole()->label)->toBe('Still saved');

    $button->delete();

    expect(Button::count())->toBe(0);
});

it('lets a toggle key be pressed when nothing is listening', function () {
    Event::listen(
        DeckStateChanged::class,
        fn () => throw new BroadcastException('nothing listening'),
    );

    $button = Button::factory()->toggle('mic_muted')->create();

    Pest\Laravel\postJson(route('buttons.run', $button))
        ->assertOk()
        ->assertJson(['ok' => true, 'state' => true]);
});
