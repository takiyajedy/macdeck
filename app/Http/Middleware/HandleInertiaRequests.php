<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * What the page needs to open a websocket, or null when broadcasting is
     * off. Served from here rather than baked in by Vite, so changing the key
     * does not mean rebuilding the assets.
     *
     * @return array<string, mixed>|null
     */
    private function reverb(): ?array
    {
        if (config('broadcasting.default') !== 'reverb') {
            return null;
        }

        $key = config('broadcasting.connections.reverb.key');

        return $key === null ? null : [
            'key' => $key,
            'port' => (int) config('deck.reverb_port'),
            'scheme' => (string) config('broadcasting.connections.reverb.options.scheme', 'http'),
        ];
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'reverb' => $this->reverb(),
        ];
    }
}
