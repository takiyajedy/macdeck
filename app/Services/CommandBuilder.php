<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ActionType;
use App\Exceptions\InvalidActionException;
use App\Models\Button;

/**
 * Turns a stored button into the argv array that will be executed.
 *
 * This is the single mapping from `action_type` + `payload` to a command: both
 * ActionRunner (which executes it) and CommandPreview (which shows it in the
 * edit panel) go through here, so the two can never drift.
 *
 * Commands are always argv arrays, never shell strings, and every value that
 * comes from the payload is validated here.
 */
class CommandBuilder
{
    /** Modifier names accepted in a `keystroke` payload. */
    public const MODIFIERS = ['command', 'shift', 'option', 'control'];

    /** Keys that have no printable character, pressed with `key code`. */
    public const KEY_CODES = [
        'return' => 36, 'enter' => 76, 'tab' => 48, 'space' => 49,
        'delete' => 51, 'escape' => 53, 'forward_delete' => 117,
        'home' => 115, 'end' => 119, 'page_up' => 116, 'page_down' => 121,
        'left' => 123, 'right' => 124, 'down' => 125, 'up' => 126,
        'f1' => 122, 'f2' => 120, 'f3' => 99, 'f4' => 118, 'f5' => 96,
        'f6' => 97, 'f7' => 98, 'f8' => 100, 'f9' => 101, 'f10' => 109,
        'f11' => 103, 'f12' => 111,
    ];

    /** `media` payload commands. */
    public const MEDIA_COMMANDS = [
        'playpause', 'next', 'previous', 'volume_up', 'volume_down', 'mute',
    ];

    /** Characters a `keystroke` payload may send directly. */
    private const PRINTABLE_KEY = "/^[a-zA-Z0-9`\\-=\\[\\];',.\\/ ]$/";

    /** How much the volume keys move, in percent. */
    private const VOLUME_STEP = 6;

    /**
     * @return list<string>
     *
     * @throws InvalidActionException
     */
    public function build(Button $button): array
    {
        return match ($button->action_type) {
            ActionType::App => ['open', '-a', $this->appName($button)],
            ActionType::Url => ['open', $this->url($button)],
            ActionType::Shortcut => ['shortcuts', 'run', $this->shortcutName($button)],
            ActionType::Script => ['bash', $this->scriptPath($button)],
            ActionType::Keystroke => $this->osascript($this->keystrokeLines($button)),
            ActionType::Osascript => $this->osascript($this->ownScriptLines($button)),
            ActionType::Media => $this->osascript($this->mediaLines($button)),
        };
    }

    private function appName(Button $button): string
    {
        return $this->requiredString($button, 'app', 'An app key needs an app name.');
    }

    private function url(Button $button): string
    {
        $url = $this->requiredString($button, 'url', 'A URL key needs a URL.');

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new InvalidActionException("Not a valid URL: {$url}");
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidActionException("Only http and https URLs can be opened, got: {$scheme}");
        }

        return $url;
    }

    private function shortcutName(Button $button): string
    {
        return $this->requiredString($button, 'name', 'A shortcut key needs a shortcut name.');
    }

    /**
     * Resolve a script inside the configured directory. basename() drops any
     * traversal in the stored path, and the realpath prefix check also catches
     * a symlink that points out of the jail.
     */
    private function scriptPath(Button $button): string
    {
        $requested = $this->requiredString($button, 'path', 'A script key needs a file name.');

        $dir = realpath((string) config('deck.scripts_path'));

        if ($dir === false) {
            throw new InvalidActionException('The scripts directory does not exist: '.config('deck.scripts_path'));
        }

        $path = realpath($dir.DIRECTORY_SEPARATOR.basename($requested));

        if ($path === false || ! str_starts_with($path, $dir.DIRECTORY_SEPARATOR) || ! is_file($path)) {
            throw new InvalidActionException("No such script in the deck scripts directory: {$requested}");
        }

        return $path;
    }

    /** @return list<string> */
    private function keystrokeLines(Button $button): array
    {
        $key = $button->payloadValue('key');

        if (! is_string($key) || $key === '') {
            throw new InvalidActionException('A keys key needs a key to press.');
        }

        $press = match (true) {
            array_key_exists(strtolower($key), self::KEY_CODES) => 'key code '.self::KEY_CODES[strtolower($key)],
            (bool) preg_match(self::PRINTABLE_KEY, $key) => 'keystroke "'.$this->escape($key).'"',
            default => throw new InvalidActionException("Not a key that can be pressed: {$key}"),
        };

        return ['tell application "System Events" to '.$press.$this->modifiers($button)];
    }

    /** The `using {command down, shift down}` clause, or '' when there are none. */
    private function modifiers(Button $button): string
    {
        $modifiers = $button->payloadValue('modifiers', []);

        if (! is_array($modifiers) || $modifiers === []) {
            return '';
        }

        $down = [];

        foreach ($modifiers as $modifier) {
            if (! is_string($modifier) || ! in_array(strtolower($modifier), self::MODIFIERS, true)) {
                throw new InvalidActionException('Not a modifier key: '.(is_string($modifier) ? $modifier : gettype($modifier)));
            }

            $down[] = strtolower($modifier).' down';
        }

        return ' using {'.implode(', ', array_unique($down)).'}';
    }

    /**
     * The `osascript` type is the one place a stored script is run as written.
     * It is only editable from the paired tablet's edit mode.
     *
     * @return list<string>
     */
    private function ownScriptLines(Button $button): array
    {
        $script = $this->requiredString($button, 'script', 'An AppleScript key needs a script.');

        return array_values(array_filter(preg_split('/\R/', $script) ?: []));
    }

    /** @return list<string> */
    private function mediaLines(Button $button): array
    {
        $command = $button->payloadValue('command');

        if (! is_string($command) || ! in_array($command, self::MEDIA_COMMANDS, true)) {
            throw new InvalidActionException('Not a media command: '.(is_string($command) ? $command : gettype($command)));
        }

        return match ($command) {
            'playpause' => $this->player('playpause'),
            'next' => $this->player('next track'),
            'previous' => $this->player('previous track'),
            'volume_up' => $this->volume(up: true),
            'volume_down' => $this->volume(up: false),
            'mute' => ['set volume output muted (not (output muted of (get volume settings)))'],
        };
    }

    /**
     * Send a transport command to whichever player is running, preferring Spotify.
     *
     * @return list<string>
     */
    private function player(string $command): array
    {
        return [
            'if application "Spotify" is running then',
            "\ttell application \"Spotify\" to {$command}",
            'else',
            "\ttell application \"Music\" to {$command}",
            'end if',
        ];
    }

    /**
     * Step the output volume, clamped so AppleScript never gets a value out of range.
     *
     * @return list<string>
     */
    private function volume(bool $up): array
    {
        $step = self::VOLUME_STEP;

        return $up
            ? [
                'set v to output volume of (get volume settings)',
                "if v + {$step} < 100 then",
                "\tset volume output volume (v + {$step})",
                'else',
                "\tset volume output volume 100",
                'end if',
            ]
            : [
                'set v to output volume of (get volume settings)',
                "if v - {$step} > 0 then",
                "\tset volume output volume (v - {$step})",
                'else',
                "\tset volume output volume 0",
                'end if',
            ];
    }

    /**
     * osascript joins repeated -e arguments with newlines, so one -e per line
     * keeps multi-line AppleScript out of a single quoted blob.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function osascript(array $lines): array
    {
        if ($lines === []) {
            throw new InvalidActionException('Nothing to run.');
        }

        $command = ['osascript'];

        foreach ($lines as $line) {
            $command[] = '-e';
            $command[] = $line;
        }

        return $command;
    }

    private function requiredString(Button $button, string $key, string $message): string
    {
        $value = $button->payloadValue($key);

        if (! is_string($value) || trim($value) === '') {
            throw new InvalidActionException($message);
        }

        if (str_contains($value, "\0")) {
            throw new InvalidActionException("Invalid value for {$key}.");
        }

        return trim($value);
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], $value);
    }
}
