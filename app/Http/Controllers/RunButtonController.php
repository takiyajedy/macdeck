<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\InvalidActionException;
use App\Models\Button;
use App\Services\ActionRunner;
use App\Support\ServerRuntime;
use Illuminate\Http\JsonResponse;

/**
 * The only endpoint that runs anything. It takes a button id and nothing else.
 */
class RunButtonController extends Controller
{
    public function __invoke(
        Button $button,
        ActionRunner $runner,
        ServerRuntime $runtime,
    ): JsonResponse {
        if ($button->action_type->needsSystemEvents() && ! $runtime->canSendSystemEvents()) {
            return response()->json([
                'ok' => false,
                'output' => "Run this from the deck ({$runtime->deckUrl()}). Herd can't send keystrokes.",
            ], 409);
        }

        try {
            $result = $runner->run($button);
        } catch (InvalidActionException $e) {
            return response()->json(['ok' => false, 'output' => $e->getMessage()], 422);
        }

        // An action that fails is still a handled request: the tablet reads `ok`.
        return response()->json($result->toArray());
    }
}
