<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\ProcessEnvironment;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Reads the Mac's output volume for the deck footer.
 *
 * `get volume settings` is a standard addition, not System Events, so this
 * works under Herd too and needs no Accessibility grant. Phase 6 replaces the
 * per-request read with a scheduled poll that broadcasts changes.
 */
class SystemVolume
{
    /** Seconds the reading is reused for, so one page load costs one process. */
    public const CACHE_SECONDS = 2;

    public function __construct(
        private readonly ProcessEnvironment $environment,
    ) {}

    /**
     * @return array{level: int|null, muted: bool|null}
     */
    public function read(): array
    {
        return cache()->remember('deck.volume', self::CACHE_SECONDS, fn () => $this->probe());
    }

    /**
     * @return array{level: int|null, muted: bool|null}
     */
    private function probe(): array
    {
        $unknown = ['level' => null, 'muted' => null];

        try {
            $result = Process::env($this->environment->toArray())
                ->timeout(3)
                ->run([
                    'osascript',
                    '-e', 'set s to get volume settings',
                    '-e', 'return (output volume of s as string) & "," & (output muted of s as string)',
                ]);
        } catch (Throwable) {
            return $unknown;
        }

        if (! $result->successful()) {
            return $unknown;
        }

        $parts = explode(',', trim($result->output()));

        if (count($parts) !== 2) {
            return $unknown;
        }

        [$level, $muted] = $parts;

        return [
            'level' => is_numeric($level) ? max(0, min(100, (int) $level)) : null,
            'muted' => match (strtolower(trim($muted))) {
                'true' => true,
                'false' => false,
                default => null,
            },
        ];
    }
}
