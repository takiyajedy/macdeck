<?php

declare(strict_types=1);

namespace App\Enums;

enum DeckMode: string
{
    /** USB-C + `adb reverse`; server bound to 127.0.0.1, no PIN. */
    case Usb = 'usb';

    /** Same Wi-Fi; server bound to 0.0.0.0, PIN pairing required. */
    case Lan = 'lan';

    public static function current(): self
    {
        return self::from((string) config('deck.mode'));
    }

    public function bindHost(): string
    {
        return match ($this) {
            self::Usb => '127.0.0.1',
            self::Lan => '0.0.0.0',
        };
    }

    public function requiresPairing(): bool
    {
        return $this === self::Lan;
    }
}
