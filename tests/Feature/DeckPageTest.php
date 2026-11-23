<?php

declare(strict_types=1);

use App\Enums\ActionType;
use App\Enums\IconSource;
use App\Models\Button;
use App\Models\DeckState;
use App\Models\Page;
use Database\Seeders\DeckSeeder;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\get;
use function Pest\Laravel\seed;

beforeEach(function () {
    Process::preventStrayProcesses();
    // Patterns are matched against Symfony's escaped command line, which
    // quotes every argument, so they need a leading wildcard.
    Process::fake([
        '*scutil*' => Process::result(output: "Azdi's MacBook Pro\n"),
        '*' => Process::result(output: "42,false,27\n"),
    ]);
});

it('renders the deck', function () {
    seed(DeckSeeder::class);

    get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Deck')
        ->has('pages', 4)
        ->has('slots', 15)
        ->where('grid', ['cols' => 5, 'rows' => 3])
        ->where('currentPage.name', 'Dev')
        ->where('connection.mode', 'usb')
        ->where('connection.host', "Azdi's MacBook Pro")
        ->where('volume', ['level' => 42, 'muted' => false])
    );
});

it('defaults to the first page and honours ?page', function () {
    seed(DeckSeeder::class);
    $media = Page::whereName('Media')->sole();

    get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('currentPage.name', 'Dev'));

    get("/?page={$media->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('currentPage.name', 'Media'));
});

it('falls back to the first page for an unknown id', function () {
    seed(DeckSeeder::class);

    get('/?page=9999')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('currentPage.name', 'Dev'));
});

it('sends empty slots as null so the grid needs no gap filling', function () {
    $page = Page::factory()->create();
    Button::factory()->for($page)->create(['position' => 0, 'label' => 'VS Code']);
    Button::factory()->for($page)->create(['position' => 14, 'label' => 'Last']);

    get('/')->assertInertia(function (AssertableInertia $assert) {
        $slots = $assert->toArray()['props']['slots'];

        expect($slots)->toHaveCount(15)
            ->and($slots[0]['label'])->toBe('VS Code')
            ->and($slots[14]['label'])->toBe('Last')
            ->and(array_slice($slots, 1, 13))->each->toBeNull();
    });
});

it('describes a key without revealing its command', function () {
    $page = Page::factory()->create();
    Button::factory()->for($page)->create([
        'position' => 0,
        'label' => 'Screenshot',
        'action_type' => ActionType::Keystroke,
        'payload' => ['key' => '4', 'modifiers' => ['command', 'shift']],
        'icon' => 'crop',
        'icon_source' => IconSource::Line,
    ]);

    get('/')->assertInertia(function (AssertableInertia $assert) {
        $key = $assert->toArray()['props']['slots'][0];

        expect($key)->toHaveKeys(['id', 'label', 'action_type', 'action_label', 'icon', 'is_on'])
            ->and($key)->not->toHaveKey('payload')
            ->and($key['action_type'])->toBe('keystroke')
            ->and($key['action_label'])->toBe('keys')
            ->and($key['icon_url'])->toBeNull();
    });
});

it('shows a toggle key in its on state', function () {
    $page = Page::factory()->create();
    Button::factory()->for($page)->toggle('mic_muted')->create(['position' => 0]);

    DeckState::set('mic_muted', false);
    get('/')->assertInertia(function (AssertableInertia $assert) {
        $key = $assert->toArray()['props']['slots'][0];
        expect($key['is_on'])->toBeFalse()
            ->and($key['label'])->toBe('Mic')
            ->and($key['icon'])->toBe('mic');
    });

    DeckState::set('mic_muted', true);
    get('/')->assertInertia(function (AssertableInertia $assert) {
        $key = $assert->toArray()['props']['slots'][0];
        expect($key['is_on'])->toBeTrue()
            ->and($key['label'])->toBe('Mic Off')
            ->and($key['icon'])->toBe('mic-off');
    });
});

it('sends the toggle states the footer reads', function () {
    seed(DeckSeeder::class);
    DeckState::set('mic_muted', true);

    get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('states.mic_muted', true)
        ->where('states.dnd', false)
    );
});

it('serves an unknown volume rather than failing the page', function () {
    Process::fake(['*' => Process::result(exitCode: 1)]);
    seed(DeckSeeder::class);

    get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('volume', ['level' => null, 'muted' => null])
    );
});

it('renders an empty deck with no pages at all', function () {
    get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('pages', 0)
        ->where('currentPage', null)
        ->has('slots', 15)
    );
});

it('serves the volume reading from cache within a page load', function () {
    seed(DeckSeeder::class);

    get('/')->assertOk();

    // One probe for the computer name, one for the volume.
    Process::assertRanTimes(fn ($process) => $process->command[0] === 'osascript', 1);
});

it('sends both faces of a toggle so the key can swap without asking again', function () {
    $page = Page::factory()->create();
    Button::factory()->for($page)->toggle('mic_muted')->create(['position' => 0]);
    DeckState::set('mic_muted', false);

    get('/')->assertInertia(function (AssertableInertia $assert) {
        $key = $assert->toArray()['props']['slots'][0];

        expect($key['label'])->toBe('Mic')
            ->and($key['off_label'])->toBe('Mic')
            ->and($key['off_icon'])->toBe('mic')
            ->and($key['on_label'])->toBe('Mic Off')
            ->and($key['on_icon'])->toBe('mic-off');
    });
});

it('falls back to the off face when a toggle has no on label', function () {
    $page = Page::factory()->create();
    Button::factory()->for($page)->toggle('mic_muted')->create([
        'position' => 0,
        'label' => 'Mute',
        'icon' => 'volume-2',
        'on_label' => null,
        'on_icon' => null,
    ]);

    get('/')->assertInertia(function (AssertableInertia $assert) {
        $key = $assert->toArray()['props']['slots'][0];

        expect($key['on_label'])->toBe('Mute')->and($key['on_icon'])->toBe('volume-2');
    });
});

/*
|--------------------------------------------------------------------------
| PWA (phase 7)
|--------------------------------------------------------------------------
*/

it('serves a manifest that installs full screen in landscape', function () {
    $manifest = json_decode(
        (string) file_get_contents(public_path('manifest.webmanifest')),
        true,
        flags: JSON_THROW_ON_ERROR,
    );

    expect($manifest['name'])->toBe('Mac Deck')
        ->and($manifest['display'])->toBe('fullscreen')
        ->and($manifest['orientation'])->toBe('landscape')
        ->and($manifest['theme_color'])->toBe('#0B0C0E')
        ->and($manifest['icons'])->toHaveCount(2);

    foreach ($manifest['icons'] as $icon) {
        expect(file_exists(public_path(ltrim($icon['src'], '/'))))->toBeTrue()
            ->and($icon['purpose'])->toContain('maskable');
    }
});

it('links the manifest from the page', function () {
    seed(DeckSeeder::class);

    get('/')->assertOk()
        ->assertSee('rel="manifest" href="/manifest.webmanifest"', false)
        ->assertSee('name="csrf-token"', false)
        ->assertSee('content="#0B0C0E"', false);
});

it('keeps the service worker away from anything that runs a key', function () {
    $worker = (string) file_get_contents(public_path('sw.js'));

    expect($worker)
        // A press is a POST, and these paths must always reach the Mac.
        ->toContain("request.method !== 'GET'")
        ->toContain("'/buttons/'")
        ->toContain("'/pair'")
        ->toContain("'/up'")
        ->toContain("'/storage/'")
        ->toContain('X-Inertia');
});
