<?php

declare(strict_types=1);

use App\Enums\ActionType;
use App\Enums\IconSource;
use App\Models\Button;
use App\Services\AppIconService;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\artisan;

beforeEach(function () {
    Process::preventStrayProcesses();
    Process::fake();
    Storage::fake('public');
});

/** Pretend the JXA script wrote a PNG, which Process::fake() cannot do. */
function fakeExtraction(): void
{
    Process::fake(['*' => function ($process) {
        if (in_array('osascript', $process->command, true)) {
            $target = end($process->command);
            @mkdir(dirname($target), 0755, true);
            file_put_contents($target, 'png-bytes');
        }

        return Process::result();
    }]);
}

it('slugs an app name into a file name', function (string $app, string $slug) {
    expect(app(AppIconService::class)->slug($app))->toBe($slug);
})->with([
    ['Visual Studio Code', 'visual-studio-code'],
    ['Google Chrome', 'google-chrome'],
    ['Safari.app', 'safari'],
    ['zoom.us', 'zoomus'],
]);

it('finds an installed app', function () {
    // Safari is on every Mac, under /Applications.
    expect(app(AppIconService::class)->resolve('Safari'))->toEndWith('Safari.app');
});

it('reports nothing for an app that is not installed', function () {
    expect(app(AppIconService::class)->extract('Definitely Not Installed Xyz'))->toBeNull();
});

it('reports nothing when the extraction writes no file', function () {
    // Process::fake() reports success without producing a PNG, which is
    // exactly what a failed JXA run looks like.
    expect(app(AppIconService::class)->extract('Safari'))->toBeNull();
});

it('stores an extracted icon on the public disk', function () {
    fakeExtraction();

    $path = app(AppIconService::class)->extract('Safari');

    expect($path)->toBe('icons/safari.png');

    Process::assertRan(fn ($process) => in_array('sips', $process->command, true));
});

it('reuses a stored icon unless forced', function () {
    fakeExtraction();
    $icons = app(AppIconService::class);
    $extracted = fn ($process) => in_array('osascript', $process->command, true);

    $icons->extract('Safari');
    $icons->extract('Safari');

    // The second call found the stored file and spawned nothing.
    Process::assertRanTimes($extracted, 1);

    $icons->extract('Safari', force: true);

    Process::assertRanTimes($extracted, 2);
});

/*
|--------------------------------------------------------------------------
| The observer
|--------------------------------------------------------------------------
*/

it('extracts an icon when an app key is saved', function () {
    fakeExtraction();

    $button = Button::factory()->create([
        'action_type' => ActionType::App,
        'icon_source' => IconSource::Auto,
        'payload' => ['app' => 'Safari'],
    ]);

    expect($button->icon_path)->toBe('icons/safari.png');
});

it('re-extracts when the app changes', function () {
    fakeExtraction();
    $button = Button::factory()->create(['payload' => ['app' => 'Safari']]);

    $button->update(['payload' => ['app' => 'Notes']]);

    expect($button->fresh()->icon_path)->toBe('icons/notes.png');
});

it('keeps no image for a line icon', function () {
    fakeExtraction();
    $button = Button::factory()->create(['payload' => ['app' => 'Safari']]);
    expect($button->icon_path)->not->toBeNull();

    $button->update(['icon_source' => IconSource::Line, 'icon' => 'code']);

    expect($button->fresh()->icon_path)->toBeNull();
});

it('keeps no image when the key stops being an app key', function () {
    fakeExtraction();
    $button = Button::factory()->create(['payload' => ['app' => 'Safari']]);

    $button->update([
        'action_type' => ActionType::Url,
        'payload' => ['url' => 'https://example.com'],
    ]);

    expect($button->fresh()->icon_path)->toBeNull();
});

it('leaves an uploaded icon alone', function () {
    $button = Button::factory()->create([
        'icon_source' => IconSource::Upload,
        'icon_path' => 'icons/uploads/mine.png',
    ]);

    $button->update(['label' => 'Renamed']);

    expect($button->fresh()->icon_path)->toBe('icons/uploads/mine.png');
});

/*
|--------------------------------------------------------------------------
| deck:sync-icons
|--------------------------------------------------------------------------
*/

it('syncs every app key', function () {
    fakeExtraction();

    $safari = Button::factory()->create(['position' => 0, 'payload' => ['app' => 'Safari']]);
    $missing = Button::factory()->create(['position' => 1, 'payload' => ['app' => 'Nope Xyz']]);
    $url = Button::factory()->create([
        'position' => 2,
        'action_type' => ActionType::Url,
        'icon_source' => IconSource::Line,
        'payload' => ['url' => 'https://example.com'],
    ]);

    artisan('deck:sync-icons')
        ->expectsOutputToContain('Not installed, no icon: Nope Xyz')
        ->assertSuccessful();

    expect($safari->fresh()->icon_path)->toBe('icons/safari.png')
        ->and($missing->fresh()->icon_path)->toBeNull()
        ->and($url->fresh()->icon_path)->toBeNull();
});

it('says so when there is nothing to sync', function () {
    artisan('deck:sync-icons')->expectsOutputToContain('No app keys to sync.')->assertSuccessful();
});
