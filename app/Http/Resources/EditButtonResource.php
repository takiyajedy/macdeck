<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Button;
use App\Services\CommandPreview;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * A key as the edit panel needs it: everything ButtonResource hides, plus the
 * command it would run, rendered by the same mapping the runner uses.
 *
 * @mixin Button
 */
class EditButtonResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'page_id' => $this->page_id,
            'position' => $this->position,
            'label' => $this->label,
            'action_type' => $this->action_type->value,
            'action_label' => $this->action_type->label(),
            'payload' => $this->payload,
            'icon' => $this->icon,
            'icon_source' => $this->icon_source->value,
            'icon_url' => $this->icon_path === null
                ? null
                : Storage::disk('public')->url($this->icon_path),
            'toggle_key' => $this->toggle_key,
            'on_label' => $this->on_label,
            'on_icon' => $this->on_icon,
            'command' => app(CommandPreview::class)->for($this->resource),
            'needs_system_events' => $this->action_type->needsSystemEvents(),
        ];
    }
}
