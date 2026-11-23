<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Page;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PageController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:24'],
        ]);

        $page = Page::query()->create([
            'name' => $data['name'],
            'sort_order' => (int) Page::query()->max('sort_order') + 1,
        ]);

        return redirect()->route('edit', ['page' => $page->id])
            ->with('status', "Added page \"{$page->name}\".");
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        $page->update($request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:24'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]));

        return back()->with('status', 'Page saved.');
    }

    public function destroy(Page $page): RedirectResponse
    {
        $name = $page->name;
        // Buttons go with it: the foreign key cascades.
        $page->delete();

        return redirect()->route('edit')->with('status', "Removed page \"{$name}\".");
    }
}
