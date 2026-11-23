<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The layout changed, so every open client should refetch it. Carries only the
 * page id: the client reloads its props rather than patching state by hand.
 *
 * Broadcast now rather than queued: the deck has no queue worker and no
 * reason for one, and a key that follows the Mac two seconds later is the
 * whole point.
 */
class ButtonsUpdated implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ?int $pageId = null,
    ) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new Channel('deck')];
    }

    public function broadcastAs(): string
    {
        return 'deck.buttons';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['page_id' => $this->pageId];
    }
}
