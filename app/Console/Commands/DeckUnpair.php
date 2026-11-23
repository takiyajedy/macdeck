<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\PairedDevice;
use Illuminate\Console\Command;

class DeckUnpair extends Command
{
    protected $signature = 'deck:unpair {id? : The device to revoke} {--all : Revoke every paired device}';

    protected $description = 'Revoke a paired tablet';

    public function handle(): int
    {
        if ($this->option('all')) {
            $count = PairedDevice::query()->count();
            PairedDevice::query()->delete();
            $this->components->info("Revoked {$count} device(s).");

            return self::SUCCESS;
        }

        $id = $this->argument('id');

        if ($id === null) {
            return $this->listDevices();
        }

        $device = PairedDevice::query()->find($id);

        if ($device === null) {
            $this->components->error("No paired device with id {$id}.");

            return self::FAILURE;
        }

        $device->delete();
        $this->components->info("Revoked \"{$device->name}\".");

        return self::SUCCESS;
    }

    private function listDevices(): int
    {
        $devices = PairedDevice::query()->orderBy('id')->get();

        if ($devices->isEmpty()) {
            $this->components->info('No paired devices.');

            return self::SUCCESS;
        }

        $this->table(
            ['id', 'name', 'last seen'],
            $devices->map(fn (PairedDevice $device) => [
                $device->id,
                $device->name,
                $device->last_seen_at?->diffForHumans() ?? 'never',
            ])->all(),
        );
        $this->line('  Revoke one with <fg=yellow>php artisan deck:unpair {id}</>, or all with <fg=yellow>--all</>.');

        return self::SUCCESS;
    }
}
