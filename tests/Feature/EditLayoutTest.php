<?php

declare(strict_types=1);

use App\Enums\ActionType;
use App\Enums\IconSource;
use App\Models\Button;
use App\Models\Page;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

beforeEach(function () {
    Process::preventStrayProcesses();
    Process::fake();
});

function buttonPayload(array $overrides = []): array
{
    return array_merge([
        'label' => 'VS Code',
        'action_type' => 'app',
        'payload' => ['app' => 'Visual Studio Code'],
        'icon' => 'code',
        'icon_source' => 'auto',
        'toggle_key' => null,
        'on_label' => null,
        'on_icon' => null,
    ], $overrides);
}

/*
|--------------------------------------------------------------------------
| The edit screen
|--------------------------------------------------------------------------
*/

it('renders edit mode with everything the panel needs', function () {
    $page = Page::factory()->create(['name' => 'Dev']);
    Button::factory()->for($page)->create(['position' => 0]);

    get('/edit')->assertOk()->assertInertia(fn (AssertableInertia $assert) => $assert
        ->component('Edit')
        ->has('slots', 15)
        ->has('actionTypes', 7)
        ->has('modifiers', 4)
        ->has('mediaCommands', 6)
        ->where('currentPage.name', 'Dev')
        ->where('grid', ['cols' => 5, 'rows' => 3])
    );
});

it('shows the command a key would run', function () {
    $page = Page::factory()->create();
    Button::factory()->for($page)->create([
        'position' => 0,
        'action_type' => ActionType::App,
        'payload' => ['app' => 'Visual Studio Code'],
    ]);

    get('/edit')->assertInertia(function (AssertableInertia $assert) {
        $key = $assert->toArray()['props']['slots'][0];

        expect($key['command'])->toBe("$ open -a 'Visual Studio Code'")
            // Unlike the deck, the edit panel does get the payload.
            ->and($key['payload'])->toBe(['app' => 'Visual Studio Code']);
    });
});

it('offers only runnable scripts', function () {
    get('/edit')->assertInertia(function (AssertableInertia $assert) {
        $scripts = $assert->toArray()['props']['scripts'];

        expect($scripts)->toContain('clear.sh', 'serve.sh')
            // _lib.sh is sourced by the others, not run on its own.
            ->and($scripts)->not->toContain('_lib.sh');
    });
});

it('preselects the slot the deck sent it to', function () {
    $page = Page::factory()->create();

    get("/edit?page={$page->id}&slot=7")
        ->assertInertia(fn (AssertableInertia $assert) => $assert->where('selected', 7));
});

/*
|--------------------------------------------------------------------------
| Creating, updating, removing
|--------------------------------------------------------------------------
*/

it('adds a key to an empty slot', function () {
    $page = Page::factory()->create();

    post('/buttons', buttonPayload(['page_id' => $page->id, 'position' => 4]))
        ->assertRedirect();

    $button = Button::sole();
    expect($button->position)->toBe(4)
        ->and($button->label)->toBe('VS Code')
        ->and($button->action_type)->toBe(ActionType::App);
});

it('refuses a slot that is taken', function () {
    $page = Page::factory()->create();
    Button::factory()->for($page)->create(['position' => 4]);

    post('/buttons', buttonPayload(['page_id' => $page->id, 'position' => 4]))
        ->assertSessionHasErrors('position');

    expect(Button::count())->toBe(1);
});

it('refuses a slot outside the grid', function (int $position) {
    $page = Page::factory()->create();

    post('/buttons', buttonPayload(['page_id' => $page->id, 'position' => $position]))
        ->assertSessionHasErrors('position');
})->with([15, 99, -1]);

it('updates a key', function () {
    $button = Button::factory()->create(['label' => 'Old']);

    patch("/buttons/{$button->id}", buttonPayload([
        'label' => 'Chrome',
        'payload' => ['app' => 'Google Chrome'],
    ]))->assertRedirect();

    expect($button->fresh()->label)->toBe('Chrome')
        ->and($button->fresh()->payloadValue('app'))->toBe('Google Chrome');
});

it('drops the old target when the action type changes', function () {
    $button = Button::factory()->create([
        'action_type' => ActionType::App,
        'payload' => ['app' => 'Visual Studio Code'],
    ]);

    patch("/buttons/{$button->id}", buttonPayload([
        'label' => 'Docs',
        'action_type' => 'url',
        'payload' => ['url' => 'https://example.com'],
    ]))->assertRedirect();

    expect($button->fresh()->payload)->toBe(['url' => 'https://example.com']);
});

it('removes a key', function () {
    $button = Button::factory()->create();

    delete("/buttons/{$button->id}")->assertRedirect();

    expect(Button::count())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Validation runs the real command builder
|--------------------------------------------------------------------------
*/

it('refuses a payload the runner would reject', function (array $payload, string $type) {
    $page = Page::factory()->create();

    post('/buttons', buttonPayload([
        'page_id' => $page->id,
        'position' => 0,
        'action_type' => $type,
        'payload' => $payload,
    ]))->assertSessionHasErrors();

    expect(Button::count())->toBe(0);
})->with([
    'script outside the jail' => [['path' => '../../etc/passwd'], 'script'],
    'script that does not exist' => [['path' => 'nope.sh'], 'script'],
    'file url' => [['url' => 'file:///etc/passwd'], 'url'],
    'unknown modifier' => [['key' => 'a', 'modifiers' => ['hyper']], 'keystroke'],
    'unpressable key' => [['key' => '" & do shell script "whoami'], 'keystroke'],
    'unknown media command' => [['command' => 'selfdestruct'], 'media'],
    'empty app' => [['app' => ''], 'app'],
]);

it('accepts a payload the runner is happy with', function (array $payload, string $type) {
    $page = Page::factory()->create();

    post('/buttons', buttonPayload([
        'page_id' => $page->id,
        'position' => 0,
        'action_type' => $type,
        'payload' => $payload,
        'icon_source' => 'line',
    ]))->assertSessionHasNoErrors();

    expect(Button::count())->toBe(1);
})->with([
    'app' => [['app' => 'Visual Studio Code'], 'app'],
    'url' => [['url' => 'https://example.com'], 'url'],
    'shortcut' => [['name' => 'Toggle Focus'], 'shortcut'],
    'script' => [['path' => 'clear.sh'], 'script'],
    'keystroke' => [['key' => '4', 'modifiers' => ['command', 'shift']], 'keystroke'],
    'named key' => [['key' => 'escape'], 'keystroke'],
    'applescript' => [['script' => 'tell application "Finder" to activate'], 'osascript'],
    'media' => [['command' => 'playpause'], 'media'],
]);

it('only binds a toggle to a known state', function () {
    $page = Page::factory()->create();

    post('/buttons', buttonPayload([
        'page_id' => $page->id,
        'position' => 0,
        'toggle_key' => 'not_a_state',
    ]))->assertSessionHasErrors('toggle_key');
});

/*
|--------------------------------------------------------------------------
| Reordering — the unique index needs care
|--------------------------------------------------------------------------
*/

it('swaps two keys without tripping the unique index', function () {
    $page = Page::factory()->create();
    $a = Button::factory()->for($page)->create(['position' => 0, 'label' => 'A']);
    $b = Button::factory()->for($page)->create(['position' => 1, 'label' => 'B']);

    post("/pages/{$page->id}/reorder", ['buttons' => [
        ['id' => $a->id, 'position' => 1],
        ['id' => $b->id, 'position' => 0],
    ]])->assertRedirect()->assertSessionHasNoErrors();

    expect($a->fresh()->position)->toBe(1)
        ->and($b->fresh()->position)->toBe(0);
});

it('reverses a whole page', function () {
    $page = Page::factory()->create();
    $buttons = collect(range(0, 4))->map(
        fn (int $i) => Button::factory()->for($page)->create(['position' => $i, 'label' => "K{$i}"]),
    );

    post("/pages/{$page->id}/reorder", ['buttons' => $buttons
        ->map(fn (Button $b, int $i) => ['id' => $b->id, 'position' => 4 - $i])
        ->all(),
    ])->assertSessionHasNoErrors();

    expect(Button::orderBy('position')->pluck('label')->all())
        ->toBe(['K4', 'K3', 'K2', 'K1', 'K0']);
});

it('refuses a partial reorder that would strand keys', function () {
    $page = Page::factory()->create();
    $a = Button::factory()->for($page)->create(['position' => 0]);
    Button::factory()->for($page)->create(['position' => 1]);

    post("/pages/{$page->id}/reorder", ['buttons' => [
        ['id' => $a->id, 'position' => 1],
    ]])->assertSessionHasErrors('buttons');

    expect($a->fresh()->position)->toBe(0);
});

it('refuses two keys in one slot', function () {
    $page = Page::factory()->create();
    $a = Button::factory()->for($page)->create(['position' => 0]);
    $b = Button::factory()->for($page)->create(['position' => 1]);

    post("/pages/{$page->id}/reorder", ['buttons' => [
        ['id' => $a->id, 'position' => 2],
        ['id' => $b->id, 'position' => 2],
    ]])->assertSessionHasErrors('buttons');
});

/*
|--------------------------------------------------------------------------
| Pages
|--------------------------------------------------------------------------
*/

it('adds a page at the end', function () {
    Page::factory()->create(['sort_order' => 0]);
    Page::factory()->create(['sort_order' => 1]);

    post('/pages', ['name' => 'Streaming'])->assertRedirect();

    expect(Page::whereName('Streaming')->value('sort_order'))->toBe(2);
});

it('renames a page', function () {
    $page = Page::factory()->create(['name' => 'Dev']);

    patch("/pages/{$page->id}", ['name' => 'Code'])->assertRedirect();

    expect($page->fresh()->name)->toBe('Code');
});

it('removes a page and its keys', function () {
    $page = Page::factory()->create();
    Button::factory()->for($page)->create(['position' => 0]);

    delete("/pages/{$page->id}")->assertRedirect();

    expect(Page::count())->toBe(0)->and(Button::count())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Icon upload
|--------------------------------------------------------------------------
*/

it('accepts an uploaded icon', function () {
    Storage::fake('public');
    $button = Button::factory()->create();

    post("/buttons/{$button->id}/icon", [
        'icon' => UploadedFile::fake()->image('logo.png', 64, 64),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $button->refresh();

    expect($button->icon_source)->toBe(IconSource::Upload)
        ->and($button->icon_path)->toStartWith('icons/uploads/');

    Storage::disk('public')->assertExists($button->icon_path);
});

it('refuses an icon that is not an image or is too big', function (UploadedFile $file) {
    Storage::fake('public');
    $button = Button::factory()->create();

    post("/buttons/{$button->id}/icon", ['icon' => $file])
        ->assertSessionHasErrors('icon');
})->with([
    'a script' => fn () => UploadedFile::fake()->create('evil.sh', 10, 'text/x-shellscript'),
    'too big' => fn () => UploadedFile::fake()->create('huge.png', 2048, 'image/png'),
]);
