<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ActionType;
use App\Enums\IconSource;
use Database\Factories\ButtonFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One key on the deck. The tablet only ever sends this row's id; the command is
 * built server-side from `action_type` + `payload`.
 */
class Button extends Model
{
    /** @use HasFactory<ButtonFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'page_id',
        'position',
        'label',
        'action_type',
        'payload',
        'icon',
        'icon_source',
        'icon_path',
        'toggle_key',
        'on_label',
        'on_icon',
    ];

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /**
     * The toggle state this key reflects, if it is a toggle.
     *
     * @return BelongsTo<DeckState, $this>
     */
    public function deckState(): BelongsTo
    {
        return $this->belongsTo(DeckState::class, 'toggle_key', 'key');
    }

    /** @return HasMany<ActionLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(ActionLog::class);
    }

    public function isToggle(): bool
    {
        return $this->toggle_key !== null;
    }

    /** Payload value, e.g. `$button->payloadValue('app')`. */
    public function payloadValue(string $key, mixed $default = null): mixed
    {
        return data_get($this->payload, $key, $default);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'payload' => 'array',
            'action_type' => ActionType::class,
            'icon_source' => IconSource::class,
        ];
    }
}
