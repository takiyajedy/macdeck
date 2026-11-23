<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One run of one key. Trimmed to the most recent `deck.log_limit` rows.
 *
 * @property int $id
 * @property int|null $button_id
 * @property bool $ok
 * @property int $duration_ms
 * @property string|null $output
 * @property Carbon|null $created_at
 * @property-read Button|null $button
 */
class ActionLog extends Model
{
    public const UPDATED_AT = null;

    /** Output longer than this is cut before storing. */
    public const OUTPUT_LIMIT = 2000;

    /** @var list<string> */
    protected $fillable = [
        'button_id',
        'ok',
        'duration_ms',
        'output',
    ];

    /** @return BelongsTo<Button, $this> */
    public function button(): BelongsTo
    {
        return $this->belongsTo(Button::class);
    }

    public static function record(?int $buttonId, bool $ok, int $durationMs, ?string $output): self
    {
        $log = static::query()->create([
            'button_id' => $buttonId,
            'ok' => $ok,
            'duration_ms' => $durationMs,
            'output' => $output === null ? null : mb_strimwidth($output, 0, self::OUTPUT_LIMIT, '…'),
        ]);

        static::prune();

        return $log;
    }

    /** Keep only the newest `deck.log_limit` rows. */
    public static function prune(): void
    {
        $limit = (int) config('deck.log_limit');

        if ($limit <= 0) {
            return;
        }

        $cutoff = static::query()
            ->orderByDesc('id')
            ->skip($limit - 1)
            ->take(1)
            ->value('id');

        if ($cutoff !== null) {
            static::query()->where('id', '<', $cutoff)->delete();
        }
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'ok' => 'boolean',
            'duration_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
