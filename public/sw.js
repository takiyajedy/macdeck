/*
 * Mac Deck service worker.
 *
 * It exists for one reason: an installed PWA needs one, and the app shell
 * should still paint when the Mac is asleep or the cable is out. It must
 * never stand between a key press and the Mac, so anything that runs an
 * action, pairs a device, or reports state is left strictly alone.
 */
const CACHE = 'mac-deck-v1';

/** Paths the cache must never touch. */
const NEVER_CACHE = [
    '/buttons/', // running a key
    '/pages/', // editing the layout
    '/pair', // pairing
    '/up', // the latency probe
    '/storage/', // app icons, which change when a key is retargeted
    '/broadcasting/', // websocket auth
    '/_inertia/',
];

self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            const names = await caches.keys();
            await Promise.all(
                names
                    .filter((name) => name !== CACHE)
                    .map((name) => caches.delete(name)),
            );
            await self.clients.claim();
        })(),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    // A press is a POST. Never touch anything that is not a plain GET.
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    if (NEVER_CACHE.some((path) => url.pathname.startsWith(path))) {
        return;
    }

    // Inertia page visits are GET but carry live props.
    if (request.headers.get('X-Inertia')) {
        return;
    }

    // Build output and fonts are content hashed, so a hit is always correct.
    if (url.pathname.startsWith('/build/')) {
        event.respondWith(cacheFirst(request));

        return;
    }

    event.respondWith(networkFirst(request));
});

async function cacheFirst(request) {
    const cached = await caches.match(request);

    if (cached) {
        return cached;
    }

    const response = await fetch(request);
    await put(request, response);

    return response;
}

async function networkFirst(request) {
    try {
        const response = await fetch(request);
        await put(request, response);

        return response;
    } catch (error) {
        const cached = await caches.match(request);

        if (cached) {
            return cached;
        }

        throw error;
    }
}

async function put(request, response) {
    if (!response || !response.ok || response.type !== 'basic') {
        return;
    }

    const cache = await caches.open(CACHE);
    await cache.put(request, response.clone());
}
