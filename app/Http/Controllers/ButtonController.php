<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Events\ButtonsUpdated;
use App\Http\Requests\ReorderButtonsRequest;
use App\Http\Requests\StoreButtonRequest;
use App\Http\Requests\UpdateButtonRequest;
use App\Models\Button;
use App\Models\Page;
use App\Support\Broadcasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class ButtonController extends Controller
{
    public function store(StoreButtonRequest $request): RedirectResponse
    {
        $button = Button::query()->create($request->attributesForSave());

        return back()->with('status', "Added \"{$button->label}\".");
    }

    public function update(UpdateButtonRequest $request, Button $button): RedirectResponse
    {
        $button->update($request->attributesForSave());

        return back()->with('status', "Saved \"{$button->label}\".");
    }

    public function destroy(Button $button): RedirectResponse
    {
        $label = $button->label;
        $button->delete();

        return back()->with('status', "Removed \"{$label}\".");
    }

    /**
     * Apply a whole page's new order.
     *
     * Positions are moved out of the way before the new ones are written:
     * SQLite checks the unique index on (page_id, position) per statement, not
     * at commit, so swapping two keys directly would collide half way through.
     */
    public function reorder(ReorderButtonsRequest $request, Page $page): RedirectResponse
    {
        $order = $request->order();

        DB::transaction(function () use ($page, $order): void {
            $offset = Page::slotCount();

            Button::query()
                ->where('page_id', $page->id)
                ->increment('position', $offset);

            foreach ($order as $row) {
                Button::query()
                    ->where('page_id', $page->id)
                    ->whereKey($row['id'])
                    ->update(['position' => $row['position']]);
            }
        });

        // The reorder runs through the query builder, so no model event fired.
        Broadcasts::quietly(new ButtonsUpdated($page->id));

        return back()->with('status', 'Layout saved.');
    }
}
