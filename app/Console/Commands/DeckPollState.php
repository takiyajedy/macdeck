<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Events\VolumeChanged;
use App\Models\DeckState;
use App\Services\SystemVolume;
use App\Support\Broadcasts;
use Illuminate\Console\Command;

/**
 * Reads the Mac's real state and announces what changed, so muting from the
 * keyboard moves the key on the tablet.
 *
 * Only what macOS will tell us without extra permission is polled. Focus and
 * Do Not Disturb live in ~/Library/DoNotDisturb/DB, which is behind Full Disk
 * Access, so those keys stay on the value their last press set.
 *
 * @see MAC_DECK_PLAN.md section 12, phase 6
 */
class DeckPollState extends Command
{
    protected $signature = 'deck:poll-state';

    protected $description = 'Read the Mac volume and mic state and broadcast any change';

    private const VOLUME_CACHE_KEY = 'deck.volume.broadcast';

    public function handle(SystemVolume $volume): int
    {
        $state = $volume->all(fresh: true);

        if ($state['muted'] !== null) {
            DeckState::set('output_muted', $state['muted']);
        }

        // macOS has no "mic muted" flag; an input level of zero is what the
        // menu bar and Shortcuts both treat as muted.
        if ($state['input'] !== null) {
            DeckState::set('mic_muted', $state['input'] === 0);
        }

        $this->announceVolume($state['level'], $state['muted']);

        return self::SUCCESS;
    }

    private function announceVolume(?int $level, ?bool $muted): void
    {
        $current = ['level' => $level, 'muted' => $muted];

        if (cache()->get(self::VOLUME_CACHE_KEY) === $current) {
            return;
        }

        cache()->put(self::VOLUME_CACHE_KEY, $current, now()->addDay());

        Broadcasts::quietly(new VolumeChanged($level, $muted));
    }
}
