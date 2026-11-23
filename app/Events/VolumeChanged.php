<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The Mac's output volume moved. Separate from DeckStateChanged because the
 * footer shows a level, not a boolean.
 *
 * Broadcast now rather than queued: the deck has no queue worker and no
 * reason for one, and a key that follows the Mac two seconds later is the
 * whole point.
 */
class VolumeChanged implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ?int $level,
        public ?bool $muted,
    ) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new Channel('deck')];
    }

    public function broadcastAs(): string
    {
        return 'deck.volume';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['level' => $this->level, 'muted' => $this->muted];
    }
}
