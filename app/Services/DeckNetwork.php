<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * How the tablet reaches the Mac: the LAN address in Wi-Fi mode, and the adb
 * bridge in USB mode. Shared by deck:serve and (phase 7) deck:doctor.
 */
class DeckNetwork
{
    /** Interfaces checked for a LAN address, in order. */
    private const INTERFACES = ['en0', 'en1'];

    public function lanIp(): ?string
    {
        foreach (self::INTERFACES as $interface) {
            $ip = trim($this->run(['ipconfig', 'getifaddr', $interface]) ?? '');

            if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                return $ip;
            }
        }

        return null;
    }

    public function adbPath(): ?string
    {
        $onPath = trim($this->run(['which', 'adb']) ?? '');

        if ($onPath !== '' && is_executable($onPath)) {
            return $onPath;
        }

        foreach ((array) config('deck.adb_paths', []) as $candidate) {
            if (is_string($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Connected devices as serial => state ('device', 'unauthorized', ...).
     *
     * @return array<string, string>
     */
    public function adbDevices(): array
    {
        $adb = $this->adbPath();

        if ($adb === null) {
            return [];
        }

        $devices = [];

        foreach (explode("\n", $this->run([$adb, 'devices']) ?? '') as $line) {
            $parts = preg_split('/\s+/', trim($line)) ?: [];

            if (count($parts) === 2 && $parts[0] !== 'List') {
                $devices[$parts[0]] = $parts[1];
            }
        }

        return $devices;
    }

    /** Whether `adb reverse` is already tunnelling this port to the Mac. */
    public function hasReverse(int $port): bool
    {
        $adb = $this->adbPath();

        if ($adb === null) {
            return false;
        }

        return str_contains($this->run([$adb, 'reverse', '--list']) ?? '', "tcp:{$port}");
    }

    /** @param  list<string>  $command */
    private function run(array $command): ?string
    {
        try {
            $result = Process::timeout(5)->run($command);
        } catch (Throwable) {
            return null;
        }

        return $result->successful() ? $result->output() : null;
    }
}
