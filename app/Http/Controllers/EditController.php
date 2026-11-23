<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Response;

/**
 * Edit mode. The layout editor itself is phase 5; for now this keeps the deck's
 * Edit button and empty slots pointing somewhere real.
 */
class EditController extends Controller
{
    public function index(Request $request): Response
    {
        return inertia('Edit', [
            'pageId' => $request->integer('page') ?: null,
            'slot' => $request->has('slot') ? $request->integer('slot') : null,
        ]);
    }
}
