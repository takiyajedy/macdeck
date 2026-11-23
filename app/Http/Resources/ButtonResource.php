<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\IconSource;
use App\Models\Button;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * One key as the deck needs it. Never exposes the payload: the tablet has no
 * use for the command, and the run endpoint takes only an id.
 *
 * @mixin Button
 */
class ButtonResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray($request): array
    {
        $on = $this->toggle_key !== null && $this->deckState?->value === true;

        // Both faces of a toggle travel with the key, so the deck can show the
        // right one the moment a state flips — from a press here or from the
        // Mac itself — without asking the server again.
        $offLabel = $this->label;
        $offIcon = $this->icon;
        $onLabel = $this->on_label ?? $offLabel;
        $onIcon = $this->on_icon ?? $offIcon;

        return [
            'id' => $this->id,
            'position' => $this->position,
            'label' => $on ? $onLabel : $offLabel,
            'action_type' => $this->action_type->value,
            'action_label' => $this->action_type->label(),
            'icon' => $on ? $onIcon : $offIcon,
            'icon_url' => $this->iconUrl(),
            'is_toggle' => $this->toggle_key !== null,
            'toggle_key' => $this->toggle_key,
            'is_on' => $on,
            'off_label' => $offLabel,
            'off_icon' => $offIcon,
            'on_label' => $onLabel,
            'on_icon' => $onIcon,
        ];
    }

    /** The extracted or uploaded image, when the key has one. */
    private function iconUrl(): ?string
    {
        if ($this->icon_source === IconSource::Line || $this->icon_path === null) {
            return null;
        }

        return Storage::disk('public')->url($this->icon_path);
    }
}
