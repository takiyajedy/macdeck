<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ActionType;
use App\Enums\IconSource;
use App\Models\Button;
use App\Services\AppIconService;
use Illuminate\Console\Command;

class SyncDeckIcons extends Command
{
    protected $signature = 'deck:sync-icons {--force : Re-extract icons that are already stored}';

    protected $description = 'Extract the real macOS icon for every app key';

    public function handle(AppIconService $icons): int
    {
        $buttons = Button::query()
            ->where('action_type', ActionType::App->value)
            ->where('icon_source', IconSource::Auto->value)
            ->orderBy('page_id')
            ->orderBy('position')
            ->get();

        if ($buttons->isEmpty()) {
            $this->components->info('No app keys to sync.');

            return self::SUCCESS;
        }

        $force = (bool) $this->option('force');
        $missing = [];

        $this->withProgressBar($buttons, function (Button $button) use ($icons, $force, &$missing): void {
            $app = $button->payloadValue('app');

            if (! is_string($app) || $app === '') {
                return;
            }

            $path = $icons->extract($app, $force);

            if ($path === null) {
                $missing[] = $app;
            }

            // saveQuietly: the observer would only do this work again.
            $button->forceFill(['icon_path' => $path])->saveQuietly();
        });

        $this->newLine(2);
        $this->components->info(
            ($buttons->count() - count($missing)).' of '.$buttons->count().' app keys have a real icon.',
        );

        foreach (array_unique($missing) as $app) {
            $this->components->warn("Not installed, no icon: {$app}");
        }

        return self::SUCCESS;
    }
}
