<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\IconSource;
use App\Models\Button;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ButtonIconController extends Controller
{
    /** Where uploaded icons live on the public disk. */
    public const DIRECTORY = 'icons/uploads';

    public function store(Request $request, Button $button): RedirectResponse
    {
        $request->validate([
            'icon' => ['required', 'file', 'mimes:png,webp,svg', 'max:1024'],
        ]);

        $previous = $button->icon_source === IconSource::Upload ? $button->icon_path : null;

        $path = $request->file('icon')->store(self::DIRECTORY, 'public');

        $button->forceFill([
            'icon_source' => IconSource::Upload,
            'icon_path' => $path,
        ])->save();

        // Only ever removes a file this key owned.
        if ($previous !== null && $previous !== $path) {
            Storage::disk('public')->delete($previous);
        }

        return back()->with('status', 'Icon uploaded.');
    }
}
