<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\ActionType;
use App\Enums\IconSource;
use App\Models\Button;
use App\Services\AppIconService;

/**
 * Keeps a key's stored image in step with what it points at.
 *
 * @see MAC_DECK_PLAN.md section 6
 */
class ButtonObserver
{
    public function __construct(
        private readonly AppIconService $icons,
    ) {}

    public function saving(Button $button): void
    {
        // A line icon is drawn from the Lucide map, so no image is kept.
        if ($button->icon_source === IconSource::Line) {
            $button->icon_path = null;

            return;
        }

        // An upload is managed by ButtonIconController, not here.
        if ($button->icon_source === IconSource::Upload) {
            return;
        }

        // `auto` only means anything for an app key.
        if ($button->action_type !== ActionType::App) {
            $button->icon_path = null;

            return;
        }

        if (! $button->isDirty('payload') && $button->icon_path !== null) {
            return;
        }

        $app = $button->payloadValue('app');

        $button->icon_path = is_string($app)
            ? $this->icons->extract($app)
            : null;
    }
}
