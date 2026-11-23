<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\DeckMode;
use App\Models\PairedDevice;
use App\Services\Pairing;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * LAN mode guard: anyone on the same Wi-Fi can reach port 8000, so a device
 * has to clear PIN pairing before it can see or run anything.
 *
 * A no-op in USB mode, where the server is not on the network at all.
 *
 * @see MAC_DECK_PLAN.md section 7
 */
class EnsurePairedDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! DeckMode::current()->requiresPairing()) {
            return $next($request);
        }

        if ($request->routeIs('pair.*') || $request->is('up')) {
            return $next($request);
        }

        $device = $this->device($request);

        if ($device === null) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'output' => 'This tablet is not paired.'], 401)
                : redirect()->route('pair.show');
        }

        $device->touchLastSeen();

        return $next($request);
    }

    private function device(Request $request): ?PairedDevice
    {
        $token = $request->cookie(Pairing::COOKIE);

        return is_string($token) && $token !== ''
            ? PairedDevice::findByToken($token)
            : null;
    }
}
