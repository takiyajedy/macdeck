<?php

declare(strict_types=1);

use App\Enums\ActionType;
use App\Enums\IconSource;
use App\Models\ActionLog;
use App\Models\Button;
use App\Models\DeckState;
use App\Models\Page;
use App\Models\PairedDevice;
use Database\Seeders\DeckSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\seed;

it('seeds four pages that fit the 5x3 grid', function () {
    seed(DeckSeeder::class);

    $pages = Page::ordered()->with('buttons')->get();

    expect($pages)->toHaveCount(4)
        ->and($pages->pluck('name')->all())->toBe(['Dev', 'Media', 'Meeting', 'Apps']);

    foreach ($pages as $page) {
        expect($page->buttons)->not->toBeEmpty()
            ->and($page->buttons->count())->toBeLessThanOrEqual(15)
            ->and($page->buttons->pluck('position')->every(fn ($p) => $p >= 0 && $p <= 14))->toBeTrue()
            ->and($page->buttons->pluck('position')->duplicates())->toBeEmpty();
    }

    expect(Page::whereName('Dev')->first()->emptyPositions())->toBe([14]);
});

it('seeds every toggle state the config declares', function () {
    seed(DeckSeeder::class);

    expect(DeckState::pluck('key')->sort()->values()->all())
        ->toBe(collect(config('deck.states'))->sort()->values()->all())
        ->and(DeckState::pluck('value')->every(fn ($v) => $v === false))->toBeTrue();
});

it('casts action type, icon source and payload', function () {
    $button = Button::factory()->create([
        'action_type' => ActionType::Keystroke,
        'payload' => ['key' => '4', 'modifiers' => ['command', 'shift']],
    ]);

    $button->refresh();

    expect($button->action_type)->toBe(ActionType::Keystroke)
        ->and($button->icon_source)->toBe(IconSource::Auto)
        ->and($button->payload)->toBe(['key' => '4', 'modifiers' => ['command', 'shift']])
        ->and($button->payloadValue('modifiers'))->toBe(['command', 'shift'])
        ->and($button->position)->toBeInt();
});

it('refuses two buttons in the same slot', function () {
    $page = Page::factory()->create();
    Button::factory()->for($page)->create(['position' => 3]);

    Button::factory()->for($page)->create(['position' => 3]);
})->throws(QueryException::class);

it('allows the same slot on a different page', function () {
    Button::factory()->for(Page::factory()->create())->create(['position' => 3]);
    Button::factory()->for(Page::factory()->create())->create(['position' => 3]);

    expect(Button::where('position', 3)->count())->toBe(2);
});

it('deletes a page buttons with the page', function () {
    $page = Page::factory()->create();
    Button::factory()->for($page)->count(3)->sequence(
        ['position' => 0], ['position' => 1], ['position' => 2],
    )->create();

    $page->delete();

    expect(Button::count())->toBe(0);
});

it('links a toggle button to its state row', function () {
    DeckState::set('mic_muted', false);
    $button = Button::factory()->create(['toggle_key' => 'mic_muted']);

    expect($button->isToggle())->toBeTrue()
        ->and($button->deckState->key)->toBe('mic_muted');
});

it('flips a deck state', function () {
    expect(DeckState::isOn('dnd'))->toBeFalse()
        ->and(DeckState::toggle('dnd'))->toBeTrue()
        ->and(DeckState::isOn('dnd'))->toBeTrue()
        ->and(DeckState::toggle('dnd'))->toBeFalse();
});

it('stores only the hash of a device token', function () {
    ['device' => $device, 'token' => $token] = PairedDevice::pair('Mi Pad 5');

    expect($device->token_hash)->toBe(hash('sha256', $token))
        ->and($device->token_hash)->not->toBe($token)
        ->and(PairedDevice::findByToken($token)?->id)->toBe($device->id)
        ->and(PairedDevice::findByToken('wrong'))->toBeNull()
        ->and($device->toArray())->not->toHaveKey('token_hash');
});

it('trims long action log output', function () {
    $log = ActionLog::record(null, true, 182, str_repeat('x', 5000));

    expect(mb_strlen($log->output))->toBe(2000)
        ->and($log->ok)->toBeTrue()
        ->and($log->duration_ms)->toBe(182);
});

it('keeps only the newest action logs', function () {
    config(['deck.log_limit' => 3]);

    foreach (range(1, 6) as $i) {
        ActionLog::record(null, true, $i, "run {$i}");
    }

    expect(ActionLog::count())->toBe(3)
        ->and(ActionLog::orderBy('id')->pluck('output')->all())
        ->toBe(['run 4', 'run 5', 'run 6']);
});

it('can write a session to the database', function () {
    // phpunit.xml runs on the array driver, but the deck itself runs on the
    // database driver, so the sessions table must take what the handler writes.
    $handler = new DatabaseSessionHandler(
        DB::connection(), 'sessions', 120, app(),
    );

    expect($handler->write('session-id', 'payload'))->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'session-id')->exists())->toBeTrue();
});
