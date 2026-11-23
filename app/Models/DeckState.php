<?php

declare(strict_types=1);

namespace App\Models;

use App\Events\DeckStateChanged;
use App\Support\Broadcasts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Live on/off state a toggle key reflects, keyed by name: `mic_muted`, `dnd`,
 * `focus`, `output_muted`.
 *
 * @property string $key
 * @property bool $value
 * @property Carbon|null $updated_at
 */
class DeckState extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    public const CREATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'key',
        'value',
    ];

    public static function isOn(string $key): bool
    {
        return (bool) static::query()->whereKey($key)->value('value');
    }

    /** Flip a state and return its new value. */
    public static function toggle(string $key): bool
    {
        return static::set($key, ! static::isOn($key));
    }

    /**
     * Store a state, announcing it only when it actually changed so a poll
     * every couple of seconds does not flood every open client.
     */
    public static function set(string $key, bool $value): bool
    {
        $state = static::query()->firstOrNew(['key' => $key]);
        $changed = ! $state->exists || $state->value !== $value;

        $state->value = $value;
        $state->save();

        if ($changed) {
            Broadcasts::quietly(new DeckStateChanged($key, $value));
        }

        return $value;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'value' => 'boolean',
            'updated_at' => 'datetime',
        ];
    }
}
