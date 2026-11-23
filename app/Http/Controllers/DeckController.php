<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\DeckMode;
use App\Http\Resources\ButtonResource;
use App\Models\DeckState;
use App\Models\Page;
use App\Services\SystemVolume;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Process;
use Inertia\Response;

class DeckController extends Controller
{
    public function index(Request $request, SystemVolume $volume): Response
    {
        $pages = Page::ordered()->get(['id', 'name']);
        $current = $this->currentPage($pages, $request->integer('page'));

        $current?->load(['buttons.deckState']);

        return inertia('Deck', [
            'pages' => $pages->map(fn (Page $page) => [
                'id' => $page->id,
                'name' => $page->name,
            ])->values(),
            'currentPage' => $current === null ? null : [
                'id' => $current->id,
                'name' => $current->name,
            ],
            'slots' => $this->slots($current),
            'grid' => [
                'cols' => (int) config('deck.grid.cols'),
                'rows' => (int) config('deck.grid.rows'),
            ],
            'states' => DeckState::query()->pluck('value', 'key')
                ->map(fn ($value) => (bool) $value),
            'volume' => $volume->read(),
            'connection' => [
                'mode' => DeckMode::current()->value,
                'host' => $this->hostName(),
            ],
        ]);
    }

    /**
     * @param  Collection<int, Page>  $pages
     */
    private function currentPage(Collection $pages, int $requested): ?Page
    {
        return $pages->firstWhere('id', $requested) ?? $pages->first();
    }

    /**
     * The grid as a fixed-length list, with null for an empty slot, so the
     * client never has to work out which positions are missing.
     *
     * @return list<array<string, mixed>|null>
     */
    private function slots(?Page $page): array
    {
        $buttons = $page?->buttons->keyBy('position');

        return array_values(
            collect(range(0, Page::slotCount() - 1))
                ->map(function (int $position) use ($buttons) {
                    $button = $buttons?->get($position);

                    return $button === null
                        ? null
                        : (new ButtonResource($button))->resolve();
                })
                ->all()
        );
    }

    /** The Mac's name, as shown in the header status line. */
    private function hostName(): string
    {
        $name = cache()->remember('deck.host_name', now()->addHour(), function () {
            $result = Process::timeout(3)
                ->run(['scutil', '--get', 'ComputerName']);

            return $result->successful() ? trim($result->output()) : '';
        });

        return $name !== '' ? $name : (gethostname() ?: 'This Mac');
    }
}
