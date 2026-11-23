<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ActionType;
use App\Enums\IconSource;
use App\Observers\ButtonObserver;
use Database\Factories\ButtonFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One key on the deck. The tablet only ever sends this row's id; the command is
 * built server-side from `action_type` + `payload`.
 *
 * @property int $id
 * @property int $page_id
 * @property int $position
 * @property string $label
 * @property ActionType $action_type
 * @property array<string, mixed> $payload
 * @property string|null $icon
 * @property IconSource $icon_source
 * @property string|null $icon_path
 * @property string|null $toggle_key
 * @property string|null $on_label
 * @property string|null $on_icon
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Page $page
 * @property-read DeckState|null $deckState
 */
#[ObservedBy(ButtonObserver::class)]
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
