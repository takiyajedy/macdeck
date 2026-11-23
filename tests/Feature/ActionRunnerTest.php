<?php

declare(strict_types=1);

use App\Enums\ActionType;
use App\Exceptions\InvalidActionException;
use App\Models\ActionLog;
use App\Models\Button;
use App\Models\DeckState;
use App\Services\ActionRunner;
use App\Services\CommandBuilder;
use App\Services\CommandPreview;
use App\Support\ActionResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;

/** The argv array a button would be run with. */
function argv(array $attributes): array
{
    return app(CommandBuilder::class)->build(Button::factory()->make($attributes));
}

function runButton(array $attributes): ActionResult
{
    return app(ActionRunner::class)->run(Button::factory()->create($attributes));
}

beforeEach(function () {
    Process::preventStrayProcesses();
    Process::fake();
});

/*
|--------------------------------------------------------------------------
| Command mapping (section 5)
|--------------------------------------------------------------------------
*/

it('opens an app', function () {
    expect(argv([
        'action_type' => ActionType::App,
        'payload' => ['app' => 'Visual Studio Code'],
    ]))->toBe(['open', '-a', 'Visual Studio Code']);
});

it('opens a url', function () {
    expect(argv([
        'action_type' => ActionType::Url,
        'payload' => ['url' => 'http://localhost:8000'],
    ]))->toBe(['open', 'http://localhost:8000']);
});

it('runs a shortcut', function () {
    expect(argv([
        'action_type' => ActionType::Shortcut,
        'payload' => ['name' => 'Toggle Focus'],
    ]))->toBe(['shortcuts', 'run', 'Toggle Focus']);
});

it('runs a script from the scripts directory', function () {
    expect(argv([
        'action_type' => ActionType::Script,
        'payload' => ['path' => 'clear.sh'],
    ]))->toBe(['bash', base_path('deck-scripts/clear.sh')]);
});

it('sends a keystroke with modifiers', function () {
    expect(argv([
        'action_type' => ActionType::Keystroke,
        'payload' => ['key' => '4', 'modifiers' => ['command', 'shift']],
    ]))->toBe([
        'osascript', '-e',
        'tell application "System Events" to keystroke "4" using {command down, shift down}',
    ]);
});

it('sends a keystroke with no modifiers', function () {
    expect(argv([
        'action_type' => ActionType::Keystroke,
        'payload' => ['key' => 'a'],
    ]))->toBe(['osascript', '-e', 'tell application "System Events" to keystroke "a"']);
});

it('sends a named key as a key code', function () {
    expect(argv([
        'action_type' => ActionType::Keystroke,
        'payload' => ['key' => 'escape'],
    ]))->toBe(['osascript', '-e', 'tell application "System Events" to key code 53']);
});

it('runs an owner-authored applescript line by line', function () {
    expect(argv([
        'action_type' => ActionType::Osascript,
        'payload' => ['script' => "tell application \"Finder\"\nactivate\nend tell"],
    ]))->toBe([
        'osascript',
        '-e', 'tell application "Finder"',
        '-e', 'activate',
        '-e', 'end tell',
    ]);
});

it('maps every media command to a fixed script', function (string $command) {
    $argv = argv([
        'action_type' => ActionType::Media,
        'payload' => ['command' => $command],
    ]);

    expect($argv[0])->toBe('osascript')
        ->and($argv)->toContain('-e')
        ->and(count($argv))->toBeGreaterThan(2);
})->with(CommandBuilder::MEDIA_COMMANDS);

it('toggles system mute without touching the volume', function () {
    expect(argv([
        'action_type' => ActionType::Media,
        'payload' => ['command' => 'mute'],
    ]))->toBe([
        'osascript', '-e',
        'set volume output muted (not (output muted of (get volume settings)))',
    ]);
});

it('clamps the volume step', function () {
    expect(implode("\n", argv([
        'action_type' => ActionType::Media,
        'payload' => ['command' => 'volume_up'],
    ])))->toContain('set volume output volume 100')
        ->and(implode("\n", argv([
            'action_type' => ActionType::Media,
            'payload' => ['command' => 'volume_down'],
        ])))->toContain('set volume output volume 0');
});

/*
|--------------------------------------------------------------------------
| Rejections
|--------------------------------------------------------------------------
*/

it('rejects a script outside the scripts directory', function (string $path) {
    argv(['action_type' => ActionType::Script, 'payload' => ['path' => $path]]);
})->with([
    '../../etc/passwd',
    '../../../../../../etc/passwd',
    '/etc/passwd',
    'deck-scripts/../composer.json',
    'nope.sh',
])->throws(InvalidActionException::class);

it('rejects a script symlinked out of the jail', function () {
    $link = base_path('deck-scripts/escape.sh');
    symlink('/etc/passwd', $link);

    try {
        expect(fn () => argv([
            'action_type' => ActionType::Script,
            'payload' => ['path' => 'escape.sh'],
        ]))->toThrow(InvalidActionException::class);
    } finally {
        unlink($link);
    }
});

it('rejects a url that is not http or https', function (string $url) {
    argv(['action_type' => ActionType::Url, 'payload' => ['url' => $url]]);
})->with([
    'file:///etc/passwd',
    'javascript:alert(1)',
    'ftp://example.com',
    'not a url',
    'x-apple.systempreferences:com.apple.preference',
])->throws(InvalidActionException::class);

it('rejects an unknown modifier', function () {
    argv([
        'action_type' => ActionType::Keystroke,
        'payload' => ['key' => 'a', 'modifiers' => ['command', 'hyper'],
        ],
    ]);
})->throws(InvalidActionException::class, 'Not a modifier key: hyper');

it('rejects a key it cannot press', function (mixed $key) {
    argv(['action_type' => ActionType::Keystroke, 'payload' => ['key' => $key]]);
})->with([
    '" & do shell script "whoami',
    'ab',
    '\\',
    '',
    ['nope'],
])->throws(InvalidActionException::class);

it('rejects an unknown media command', function () {
    argv(['action_type' => ActionType::Media, 'payload' => ['command' => 'selfdestruct']]);
})->throws(InvalidActionException::class, 'Not a media command: selfdestruct');

it('rejects an empty payload for each type', function (ActionType $type) {
    argv(['action_type' => $type, 'payload' => []]);
})->with([
    ActionType::App,
    ActionType::Url,
    ActionType::Shortcut,
    ActionType::Script,
    ActionType::Keystroke,
    ActionType::Osascript,
    ActionType::Media,
])->throws(InvalidActionException::class);

/*
|--------------------------------------------------------------------------
| Running
|--------------------------------------------------------------------------
*/

it('runs the built command and never a shell string', function () {
    runButton(['action_type' => ActionType::App, 'payload' => ['app' => 'Terminal']]);

    Process::assertRan(function ($process) {
        expect($process->command)->toBeArray()->toBe(['open', '-a', 'Terminal']);

        return true;
    });
});

it('reports a failed command without failing the request', function () {
    Process::fake(['*' => Process::result(output: '', errorOutput: 'Unable to find application', exitCode: 1)]);

    $result = runButton(['action_type' => ActionType::App, 'payload' => ['app' => 'Nope']]);

    expect($result->ok)->toBeFalse()
        ->and($result->output)->toBe('Unable to find application');
});

it('reports a timeout', function () {
    Process::fake(['*' => fn () => throw new ProcessTimedOutException(
        new Symfony\Component\Process\Exception\ProcessTimedOutException(
            new Symfony\Component\Process\Process(['sleep', '60']),
            Symfony\Component\Process\Exception\ProcessTimedOutException::TYPE_GENERAL,
        ),
        Process::result(),
    )]);

    $result = runButton(['action_type' => ActionType::App, 'payload' => ['app' => 'Terminal']]);

    expect($result->ok)->toBeFalse()
        ->and($result->output)->toBe('Timed out after 15s.');
});

it('flips the toggle state after a successful run', function () {
    DeckState::set('mic_muted', false);

    $button = Button::factory()->toggle('mic_muted')->create();

    expect(app(ActionRunner::class)->run($button)->state)->toBeTrue()
        ->and(DeckState::isOn('mic_muted'))->toBeTrue()
        ->and(app(ActionRunner::class)->run($button)->state)->toBeFalse()
        ->and(DeckState::isOn('mic_muted'))->toBeFalse();
});

it('leaves the toggle state alone when the command fails', function () {
    Process::fake(['*' => Process::result(exitCode: 1)]);
    DeckState::set('mic_muted', false);

    $result = app(ActionRunner::class)->run(Button::factory()->toggle('mic_muted')->create());

    expect($result->ok)->toBeFalse()
        ->and($result->state)->toBeNull()
        ->and(DeckState::isOn('mic_muted'))->toBeFalse();
});

it('logs every run', function () {
    $button = Button::factory()->create(['payload' => ['app' => 'Terminal']]);

    app(ActionRunner::class)->run($button);

    $log = ActionLog::sole();

    expect($log->button_id)->toBe($button->id)
        ->and($log->ok)->toBeTrue()
        ->and($log->duration_ms)->toBeGreaterThanOrEqual(0);
});

/*
|--------------------------------------------------------------------------
| Preview (shares the mapping, never executes)
|--------------------------------------------------------------------------
*/

it('previews the same command it would run', function () {
    $button = Button::factory()->make([
        'action_type' => ActionType::App,
        'payload' => ['app' => 'Visual Studio Code'],
    ]);

    expect(app(CommandPreview::class)->for($button))
        ->toBe("$ open -a 'Visual Studio Code'");

    Process::assertNothingRan();
});

it('previews the reason a payload is unusable', function () {
    $button = Button::factory()->make([
        'action_type' => ActionType::Url,
        'payload' => ['url' => 'file:///etc/passwd'],
    ]);

    expect(app(CommandPreview::class)->for($button))->toStartWith('# Only http and https');
});

/*
|--------------------------------------------------------------------------
| Process environment
|--------------------------------------------------------------------------
*/

it('passes HOME and USER to the action', function () {
    // The cli-server SAPI drops both, so ActionRunner has to supply them.
    runButton(['payload' => ['app' => 'Terminal']]);

    Process::assertRan(function ($process) {
        expect($process->environment)->toHaveKeys(['HOME', 'USER', 'LANG'])
            ->and($process->environment['HOME'])->toBeString()->not->toBeEmpty()
            ->and(is_dir($process->environment['HOME']))->toBeTrue();

        return true;
    });
});

it('explains a missing automation grant instead of showing the raw error', function () {
    Process::fake(['*' => Process::result(
        errorOutput: 'execution error: Not authorized to send Apple events to System Events. (-1743)',
        exitCode: 1,
    )]);

    $result = runButton([
        'action_type' => ActionType::Keystroke,
        'payload' => ['key' => '4', 'modifiers' => ['command']],
    ]);

    expect($result->ok)->toBeFalse()
        ->and($result->output)->toStartWith('macOS has not granted Automation access')
        ->and($result->output)->toContain('System Settings');
});

it('gives system events actions a shorter leash than scripts', function () {
    expect(ActionType::Keystroke->timeout())->toBe(5)
        ->and(ActionType::Osascript->timeout())->toBe(5)
        ->and(ActionType::Media->timeout())->toBe(5)
        ->and(ActionType::Script->timeout())->toBe(15)
        ->and(ActionType::App->timeout())->toBe(15);
});

it('names the timeout it actually used', function () {
    Process::fake(['*' => fn () => throw new ProcessTimedOutException(
        new Symfony\Component\Process\Exception\ProcessTimedOutException(
            new Symfony\Component\Process\Process(['sleep', '60']),
            Symfony\Component\Process\Exception\ProcessTimedOutException::TYPE_GENERAL,
        ),
        Process::result(),
    )]);

    expect(runButton([
        'action_type' => ActionType::Keystroke,
        'payload' => ['key' => 'a'],
    ])->output)->toBe('Timed out after 5s.');
});
