<?php

declare(strict_types=1);

use App\Events\ButtonsUpdated;
use App\Events\DeckStateChanged;
use App\Events\VolumeChanged;
use App\Models\Button;
use App\Models\DeckState;
use App\Models\Page;
use App\Services\ActionRunner;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Process;

use function Pest\Laravel\artisan;
use function Pest\Laravel\post;

beforeEach(function () {
    Process::preventStrayProcesses();
    Event::fake([DeckStateChanged::class, VolumeChanged::class, ButtonsUpdated::class]);
});

/** @param  array{int,string,int}  $reading  output volume, muted, input volume */
function fakeVolume(int $output, string $muted, int $input): void
{
    Process::fake(['*' => Process::result(output: "{$output},{$muted},{$input}\n")]);
}

/*
|--------------------------------------------------------------------------
| Announcing state
|--------------------------------------------------------------------------
*/

it('announces a state change', function () {
    DeckState::set('dnd', true);

    Event::assertDispatched(
        DeckStateChanged::class,
        fn (DeckStateChanged $event) => $event->key === 'dnd' && $event->value === true,
    );
});

it('says nothing when the state is already that', function () {
    DeckState::set('dnd', true);
    Event::assertDispatchedTimes(DeckStateChanged::class, 1);

    // A poll every two seconds must not flood every open client.
    DeckState::set('dnd', true);
    DeckState::set('dnd', true);

    Event::assertDispatchedTimes(DeckStateChanged::class, 1);
});

it('announces a toggle from a key press', function () {
    Process::fake();
    DeckState::set('mic_muted', false);
    Event::assertDispatchedTimes(DeckStateChanged::class, 1);

    app(ActionRunner::class)->run(Button::factory()->toggle('mic_muted')->create());

    Event::assertDispatched(
        DeckStateChanged::class,
        fn (DeckStateChanged $event) => $event->key === 'mic_muted' && $event->value === true,
    );
});

/*
|--------------------------------------------------------------------------
| deck:poll-state
|--------------------------------------------------------------------------
*/

it('picks up a mute done on the Mac itself', function () {
    DeckState::set('output_muted', false);
    Event::assertDispatchedTimes(DeckStateChanged::class, 1);

    fakeVolume(76, 'true', 27);
    artisan('deck:poll-state')->assertSuccessful();

    expect(DeckState::isOn('output_muted'))->toBeTrue();
    Event::assertDispatched(
        DeckStateChanged::class,
        fn (DeckStateChanged $event) => $event->key === 'output_muted' && $event->value === true,
    );
});

it('treats an input level of zero as a muted mic', function () {
    fakeVolume(76, 'false', 0);
    artisan('deck:poll-state')->assertSuccessful();

    expect(DeckState::isOn('mic_muted'))->toBeTrue();
});

it('treats any input level above zero as a live mic', function () {
    DeckState::set('mic_muted', true);

    fakeVolume(76, 'false', 27);
    artisan('deck:poll-state')->assertSuccessful();

    expect(DeckState::isOn('mic_muted'))->toBeFalse();
});

it('announces the volume once per change', function () {
    fakeVolume(76, 'false', 27);
    artisan('deck:poll-state')->assertSuccessful();
    Event::assertDispatchedTimes(VolumeChanged::class, 1);

    // Same reading, nothing to say.
    artisan('deck:poll-state')->assertSuccessful();
    Event::assertDispatchedTimes(VolumeChanged::class, 1);

    fakeVolume(50, 'false', 27);
    artisan('deck:poll-state')->assertSuccessful();
    Event::assertDispatchedTimes(VolumeChanged::class, 2);
});

it('leaves the states alone when the Mac will not answer', function () {
    DeckState::set('output_muted', true);
    Event::assertDispatchedTimes(DeckStateChanged::class, 1);

    Process::fake(['*' => Process::result(exitCode: 1)]);
    artisan('deck:poll-state')->assertSuccessful();

    expect(DeckState::isOn('output_muted'))->toBeTrue();
    Event::assertDispatchedTimes(DeckStateChanged::class, 1);
});

/*
|--------------------------------------------------------------------------
| Announcing layout changes
|--------------------------------------------------------------------------
*/

it('announces a key being added, changed and removed', function () {
    Process::fake();

    $button = Button::factory()->create();
    Event::assertDispatchedTimes(ButtonsUpdated::class, 1);

    $button->update(['label' => 'Renamed']);
    Event::assertDispatchedTimes(ButtonsUpdated::class, 2);

    $button->delete();
    Event::assertDispatchedTimes(ButtonsUpdated::class, 3);
});

it('announces a reorder, which no model event would catch', function () {
    Process::fake();
    $page = Page::factory()->create();
    $a = Button::factory()->for($page)->create(['position' => 0]);
    $b = Button::factory()->for($page)->create(['position' => 1]);

    Event::assertDispatchedTimes(ButtonsUpdated::class, 2);

    post("/pages/{$page->id}/reorder", ['buttons' => [
        ['id' => $a->id, 'position' => 1],
        ['id' => $b->id, 'position' => 0],
    ]])->assertSessionHasNoErrors();

    Event::assertDispatchedTimes(ButtonsUpdated::class, 3);
});

/*
|--------------------------------------------------------------------------
| What goes over the wire
|--------------------------------------------------------------------------
*/

it('broadcasts on one public deck channel', function () {
    $state = new DeckStateChanged('mic_muted', true);
    $volume = new VolumeChanged(42, false);
    $buttons = new ButtonsUpdated(7);

    expect($state->broadcastOn()[0]->name)->toBe('deck')
        ->and($volume->broadcastOn()[0]->name)->toBe('deck')
        ->and($buttons->broadcastOn()[0]->name)->toBe('deck')
        ->and($state->broadcastAs())->toBe('deck.state')
        ->and($volume->broadcastAs())->toBe('deck.volume')
        ->and($buttons->broadcastAs())->toBe('deck.buttons')
        ->and($state->broadcastWith())->toBe(['key' => 'mic_muted', 'value' => true])
        ->and($volume->broadcastWith())->toBe(['level' => 42, 'muted' => false])
        ->and($buttons->broadcastWith())->toBe(['page_id' => 7]);
});

it('hands the page what it needs to open a socket', function () {
    Process::fake();
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.options.scheme' => 'http',
    ]);

    Pest\Laravel\get('/')->assertInertia(fn ($page) => $page
        ->where('reverb.key', 'test-key')
        ->where('reverb.port', 8080)
        ->where('reverb.scheme', 'http')
    );
});

it('hands the page nothing when broadcasting is off', function () {
    Process::fake();
    config(['broadcasting.default' => 'null']);

    Pest\Laravel\get('/')->assertInertia(fn ($page) => $page->where('reverb', null));
});
