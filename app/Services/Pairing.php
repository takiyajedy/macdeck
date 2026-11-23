<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PairedDevice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * PIN pairing for LAN mode.
 *
 * The PIN lives in the cache as a hash with a short TTL, never in the
 * database; the device token is stored only as its sha256. Both the PIN and
 * the paired devices survive a server restart because the cache is on SQLite.
 *
 * @see MAC_DECK_PLAN.md section 7
 */
class Pairing
{
    public const COOKIE = 'deck_device';

    private const PIN_KEY = 'deck.pin';

    private const ATTEMPTS_KEY = 'deck.pin.attempts';

    /** Wrong tries before the PIN is thrown away and a new one is needed. */
    public const MAX_ATTEMPTS = 5;

    /** Issue a new PIN, replacing any current one, and return it in clear. */
    public function newPin(): string
    {
        $pin = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

        Cache::put(self::PIN_KEY, Hash::make($pin), $this->ttl());
        Cache::forget(self::ATTEMPTS_KEY);

        return $pin;
    }

    public function hasPin(): bool
    {
        return is_string(Cache::get(self::PIN_KEY));
    }

    public function forgetPin(): void
    {
        Cache::forget(self::PIN_KEY);
        Cache::forget(self::ATTEMPTS_KEY);
    }

    public function attemptsLeft(): int
    {
        return max(0, self::MAX_ATTEMPTS - (int) Cache::get(self::ATTEMPTS_KEY, 0));
    }

    /**
     * Check a PIN. A wrong one burns an attempt; running out throws the PIN
     * away, so the Mac has to issue a new one.
     */
    public function check(string $pin): bool
    {
        $hash = Cache::get(self::PIN_KEY);

        if (! is_string($hash)) {
            return false;
        }

        if (Hash::check($pin, $hash)) {
            return true;
        }

        $attempts = (int) Cache::get(self::ATTEMPTS_KEY, 0) + 1;
        Cache::put(self::ATTEMPTS_KEY, $attempts, $this->ttl());

        if ($attempts >= self::MAX_ATTEMPTS) {
            $this->forgetPin();
        }

        return false;
    }

    /**
     * Pair a device and return the cookie carrying its token.
     *
     * @return array{device: PairedDevice, cookie: Cookie}
     */
    public function pair(string $name, bool $remember): array
    {
        ['device' => $device, 'token' => $token] = PairedDevice::pair($name);

        $this->forgetPin();

        return ['device' => $device, 'cookie' => $this->cookie($token, $remember)];
    }

    /**
     * httpOnly so no script can read it, SameSite=Strict so no other site can
     * make the tablet press a key. Not `secure`: LAN mode is plain http.
     */
    private function cookie(string $token, bool $remember): Cookie
    {
        return cookie(
            name: self::COOKIE,
            value: $token,
            minutes: $remember ? 60 * 24 * 365 : 0,
            secure: false,
            httpOnly: true,
            sameSite: 'strict',
        );
    }

    private function ttl(): \DateTimeInterface
    {
        return now()->addMinutes((int) config('deck.pin_ttl_minutes'));
    }
}
