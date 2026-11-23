<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\DeckMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * USB mode guard.
 *
 * The server is bound to 127.0.0.1, so only the Mac itself and the tablet
 * through `adb reverse` can reach it. This adds two checks on top:
 *
 * - the peer really is loopback, in case the bind is ever widened;
 * - the Host header is one we expect, which blocks DNS rebinding — a page in
 *   the Mac's own browser resolving an attacker's domain to 127.0.0.1 and
 *   posting to the deck.
 *
 * @see MAC_DECK_PLAN.md section 7
 */
class EnsureAllowedHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (DeckMode::current() !== DeckMode::Usb) {
            return $next($request);
        }

        if (! in_array($request->ip(), ['127.0.0.1', '::1'], true)) {
            abort(403, 'The deck is in USB mode and only answers on localhost.');
        }

        $host = strtolower(explode(':', (string) $request->getHost())[0]);

        if (! in_array($host, $this->allowedHosts(), true)) {
            abort(403, "The deck does not answer to the host '{$host}'.");
        }

        return $next($request);
    }

    /** @return list<string> */
    private function allowedHosts(): array
    {
        return array_map(
            strtolower(...),
            array_values((array) config('deck.usb_allowed_hosts', [])),
        );
    }
}
