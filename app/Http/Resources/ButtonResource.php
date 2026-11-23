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

        return [
            'id' => $this->id,
            'position' => $this->position,
            'label' => $on && $this->on_label !== null ? $this->on_label : $this->label,
            'action_type' => $this->action_type->value,
            'action_label' => $this->action_type->label(),
            'icon' => $on && $this->on_icon !== null ? $this->on_icon : $this->icon,
            'icon_url' => $this->iconUrl(),
            'is_toggle' => $this->toggle_key !== null,
            'toggle_key' => $this->toggle_key,
            'is_on' => $on,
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
