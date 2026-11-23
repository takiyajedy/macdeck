<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ActionType;
use App\Http\Resources\EditButtonResource;
use App\Models\Page;
use App\Services\CommandBuilder;
use App\Support\ServerRuntime;
use Illuminate\Http\Request;
use Inertia\Response;

class EditController extends Controller
{
    public function index(Request $request, ServerRuntime $runtime): Response
    {
        $pages = Page::ordered()->get(['id', 'name']);
        $current = $pages->firstWhere('id', $request->integer('page')) ?? $pages->first();

        $current?->load('buttons');

        return inertia('Edit', [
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
            'selected' => $request->has('slot') ? $request->integer('slot') : null,
            'actionTypes' => collect(ActionType::cases())
                ->map(fn (ActionType $type) => [
                    'value' => $type->value,
                    'label' => $type->label(),
                    'needs_system_events' => $type->needsSystemEvents(),
                ])->values(),
            'scripts' => $this->scripts(),
            'states' => (array) config('deck.states'),
            // Straight from CommandBuilder, so the panel can only offer what
            // the runner actually accepts.
            'modifiers' => CommandBuilder::MODIFIERS,
            'mediaCommands' => CommandBuilder::MEDIA_COMMANDS,
            // Herd cannot send keystrokes, so "Test on Mac" has to say so.
            'canSendSystemEvents' => $runtime->canSendSystemEvents(),
            'deckUrl' => $runtime->deckUrl(),
        ]);
    }

    /** @return list<array<string, mixed>|null> */
    private function slots(?Page $page): array
    {
        $buttons = $page?->buttons->keyBy('position');

        return array_values(
            collect(range(0, Page::slotCount() - 1))
                ->map(function (int $position) use ($buttons) {
                    $button = $buttons?->get($position);

                    return $button === null
                        ? null
                        : (new EditButtonResource($button))->resolve();
                })
                ->all()
        );
    }

    /**
     * Scripts a `script` key may point at. Files starting with an underscore
     * are helpers meant to be sourced, not run.
     *
     * @return list<string>
     */
    private function scripts(): array
    {
        $directory = (string) config('deck.scripts_path');

        if (! is_dir($directory)) {
            return [];
        }

        $files = array_map(
            basename(...),
            glob($directory.'/*.sh') ?: [],
        );

        return array_values(array_filter($files, fn (string $file) => ! str_starts_with($file, '_')));
    }
}
