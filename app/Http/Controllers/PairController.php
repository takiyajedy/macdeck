<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\DeckMode;
use App\Http\Requests\PairRequest;
use App\Models\PairedDevice;
use App\Services\Pairing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class PairController extends Controller
{
    public function show(Request $request, Pairing $pairing): Response|RedirectResponse
    {
        // Nothing to pair with in USB mode: the server is not on the network.
        if (! DeckMode::current()->requiresPairing()) {
            return redirect()->route('deck');
        }

        return inertia('Pair', [
            'host' => $request->getHttpHost(),
            'hasPin' => $pairing->hasPin(),
            'attemptsLeft' => $pairing->attemptsLeft(),
            'paired' => $this->isPaired($request),
        ]);
    }

    public function store(PairRequest $request, Pairing $pairing): RedirectResponse
    {
        if (! DeckMode::current()->requiresPairing()) {
            return redirect()->route('deck');
        }

        if (! $pairing->check((string) $request->input('pin'))) {
            throw ValidationException::withMessages([
                'pin' => $pairing->hasPin()
                    ? 'Wrong PIN. '.$pairing->attemptsLeft().' tries left.'
                    : 'Too many wrong tries. Run `php artisan deck:pin` on the Mac for a new PIN.',
            ]);
        }

        ['cookie' => $cookie] = $pairing->pair(
            $request->deviceName(),
            $request->boolean('remember'),
        );

        // Back to the pair screen, which now reads the cookie and shows the
        // paired state with the "Open deck" button (section 9, screen C).
        return redirect()->route('pair.show')->withCookie($cookie);
    }

    private function isPaired(Request $request): bool
    {
        $token = $request->cookie(Pairing::COOKIE);

        return is_string($token) && $token !== ''
            && PairedDevice::findByToken($token) !== null;
    }
}
