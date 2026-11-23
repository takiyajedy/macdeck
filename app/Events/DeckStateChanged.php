<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A toggle state flipped, from a key press or from the Mac itself.
 *
 * Broadcast now rather than queued: the deck has no queue worker and no
 * reason for one, and a key that follows the Mac two seconds later is the
 * whole point.
 */
class DeckStateChanged implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public string $key,
        public bool $value,
    ) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new Channel('deck')];
    }

    public function broadcastAs(): string
    {
        return 'deck.state';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['key' => $this->key, 'value' => $this->value];
    }
}
