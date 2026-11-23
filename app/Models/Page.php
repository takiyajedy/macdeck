<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A page of the deck: one tab, one 5x3 grid of slots.
 *
 * @property int $id
 * @property string $name
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Button> $buttons
 */
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'sort_order',
    ];

    /** @return HasMany<Button, $this> */
    public function buttons(): HasMany
    {
        return $this->hasMany(Button::class)->orderBy('position');
    }

    /** @param Builder<$this> $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Positions in this page's grid that have no button yet.
     *
     * @return list<int>
     */
    public function emptyPositions(): array
    {
        $taken = $this->buttons->pluck('position')->all();

        return array_values(array_diff(range(0, self::slotCount() - 1), $taken));
    }

    public static function slotCount(): int
    {
        return (int) config('deck.grid.cols') * (int) config('deck.grid.rows');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }
}
