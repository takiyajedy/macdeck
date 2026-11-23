<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The environment every deck action is run with.
 *
 * Symfony Process derives a child's environment from $_SERVER / $_ENV, and
 * PHP's built-in server (the `cli-server` SAPI that `artisan serve` uses)
 * replaces those with the request's variables on every request. HOME and USER
 * are lost that way, which breaks any script that reads them and anything that
 * needs the user's Library. They are resolved from the passwd entry instead, so
 * the value does not depend on the environment at all.
 */
class ProcessEnvironment
{
    /** @return array<string, string> */
    public function toArray(): array
    {
        return array_filter([
            'HOME' => $this->home(),
            'USER' => $this->user(),
            'LANG' => $this->fromEnv('LANG') ?? 'en_US.UTF-8',
        ], fn (?string $value) => $value !== null && $value !== '');
    }

    public function home(): ?string
    {
        return $this->fromEnv('HOME') ?? ($this->passwd()['dir'] ?? null);
    }

    public function user(): ?string
    {
        return $this->fromEnv('USER') ?? ($this->passwd()['name'] ?? null);
    }

    private function fromEnv(string $key): ?string
    {
        $value = getenv($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** @return array<string, mixed> */
    private function passwd(): array
    {
        if (! function_exists('posix_geteuid') || ! function_exists('posix_getpwuid')) {
            return [];
        }

        return posix_getpwuid(posix_geteuid()) ?: [];
    }
}
