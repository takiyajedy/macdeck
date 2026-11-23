<?php

declare(strict_types=1);

namespace App\Enums;

enum ActionType: string
{
    case App = 'app';
    case Url = 'url';
    case Shortcut = 'shortcut';
    case Script = 'script';
    case Keystroke = 'keystroke';
    case Osascript = 'osascript';
    case Media = 'media';

    /**
     * Types that drive other apps through System Events, so they need
     * Accessibility/Automation permission and cannot run under Herd's php-fpm.
     *
     * @see MAC_DECK_PLAN.md section 16
     */
    public function needsSystemEvents(): bool
    {
        return match ($this) {
            self::Keystroke, self::Osascript, self::Media => true,
            self::App, self::Url, self::Shortcut, self::Script => false,
        };
    }

    /** Short label shown in the mono line under a key. */
    public function label(): string
    {
        return match ($this) {
            self::App => 'app',
            self::Url => 'url',
            self::Shortcut => 'shortcut',
            self::Script => 'script',
            self::Keystroke => 'keys',
            self::Osascript => 'applescript',
            self::Media => 'media',
        };
    }
}
