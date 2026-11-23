<?php

declare(strict_types=1);

use App\Enums\ActionType;
use App\Models\Button;
use App\Models\DeckState;
use App\Support\ServerRuntime;
use Illuminate\Support\Facades\Process;

use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function () {
    Process::preventStrayProcesses();
    Process::fake();
});

/** Pretend this request is being served by Herd's php-fpm. */
function servedByHerd(): void
{
    app()->instance(ServerRuntime::class, new class extends ServerRuntime
    {
        public function sapi(): string
        {
            return 'fpm-fcgi';
        }
    });
}

it('runs a button and returns the result as json', function () {
    $button = Button::factory()->create([
        'action_type' => ActionType::App,
        'payload' => ['app' => 'Visual Studio Code'],
    ]);

    postJson(route('buttons.run', $button))
        ->assertOk()
        ->assertJson(['ok' => true, 'output' => ''])
        ->assertJsonStructure(['ok', 'output', 'duration_ms']);

    Process::assertRan(fn ($process) => $process->command === ['open', '-a', 'Visual Studio Code']);
});

it('returns the new state for a toggle button', function () {
    DeckState::set('mic_muted', false);
    $button = Button::factory()->toggle('mic_muted')->create();

    postJson(route('buttons.run', $button))
        ->assertOk()
        ->assertJson(['ok' => true, 'state' => true]);

    postJson(route('buttons.run', $button))
        ->assertOk()
        ->assertJson(['ok' => true, 'state' => false]);
});

it('reports a failed action as ok false, not as an http error', function () {
    Process::fake(['*' => Process::result(errorOutput: 'Unable to find application', exitCode: 1)]);

    postJson(route('buttons.run', Button::factory()->create()))
        ->assertOk()
        ->assertJson(['ok' => false, 'output' => 'Unable to find application']);
});

it('rejects a button whose payload cannot be turned into a command', function () {
    $button = Button::factory()->create([
        'action_type' => ActionType::Url,
        'payload' => ['url' => 'file:///etc/passwd'],
    ]);

    postJson(route('buttons.run', $button))
        ->assertStatus(422)
        ->assertJsonPath('ok', false)
        ->assertJsonPath('output', 'Only http and https URLs can be opened, got: file');

    Process::assertNothingRan();
});

it('refuses system events actions when served by herd', function (ActionType $type, array $payload) {
    servedByHerd();

    $button = Button::factory()->create(['action_type' => $type, 'payload' => $payload]);

    postJson(route('buttons.run', $button))
        ->assertStatus(409)
        ->assertJsonPath('ok', false)
        ->assertJsonPath('output', "Run this from the deck (localhost:8000). Herd can't send keystrokes.");

    Process::assertNothingRan();
})->with([
    'keystroke' => [ActionType::Keystroke, ['key' => '4', 'modifiers' => ['command', 'shift']]],
    'osascript' => [ActionType::Osascript, ['script' => 'tell application "Finder" to activate']],
    'media' => [ActionType::Media, ['command' => 'playpause']],
]);

it('still runs plain actions when served by herd', function (ActionType $type, array $payload) {
    servedByHerd();

    $button = Button::factory()->create(['action_type' => $type, 'payload' => $payload]);

    postJson(route('buttons.run', $button))->assertOk()->assertJsonPath('ok', true);

    Process::assertRanTimes(fn () => true, 1);
})->with([
    'app' => [ActionType::App, ['app' => 'Visual Studio Code']],
    'url' => [ActionType::Url, ['url' => 'https://example.com']],
    'shortcut' => [ActionType::Shortcut, ['name' => 'Toggle Focus']],
    'script' => [ActionType::Script, ['path' => 'clear.sh']],
]);

it('serves test on mac from the same controller', function () {
    $button = Button::factory()->create(['payload' => ['app' => 'Terminal']]);

    postJson(route('buttons.test', $button))->assertOk()->assertJsonPath('ok', true);

    Process::assertRan(fn ($process) => $process->command === ['open', '-a', 'Terminal']);
});

it('404s an unknown button', function () {
    postJson('/buttons/999/run')->assertNotFound();

    Process::assertNothingRan();
});

it('does not run anything on a get request', function () {
    Pest\Laravel\get('/buttons/1/run')->assertStatus(405);

    Process::assertNothingRan();
});

it('accepts no command from the client', function () {
    $button = Button::factory()->create([
        'action_type' => ActionType::App,
        'payload' => ['app' => 'Visual Studio Code'],
    ]);

    post(route('buttons.run', $button), [
        'command' => ['rm', '-rf', '/'],
        'action_type' => 'script',
        'payload' => ['path' => '/etc/passwd'],
    ])->assertOk();

    Process::assertRan(fn ($process) => $process->command === ['open', '-a', 'Visual Studio Code']);
    Process::assertRanTimes(fn () => true, 1);
});
