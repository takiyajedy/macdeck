<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A tablet that cleared PIN pairing in LAN mode. Only the token's sha256 is kept.
 *
 * @property int $id
 * @property string $name
 * @property string $token_hash
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PairedDevice extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'name',
        'token_hash',
        'last_seen_at',
    ];

    /** @var list<string> */
    protected $hidden = [
        'token_hash',
    ];

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Pair a device and return the plain token to hand to the client once.
     *
     * @return array{device: self, token: string}
     */
    public static function pair(string $name): array
    {
        $token = Str::random(64);

        $device = static::query()->create([
            'name' => $name,
            'token_hash' => static::hashToken($token),
            'last_seen_at' => now(),
        ]);

        return ['device' => $device, 'token' => $token];
    }

    public static function findByToken(string $token): ?self
    {
        return static::query()
            ->where('token_hash', static::hashToken($token))
            ->first();
    }

    public function touchLastSeen(): void
    {
        $this->forceFill(['last_seen_at' => now()])->saveQuietly();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
        ];
    }
}
