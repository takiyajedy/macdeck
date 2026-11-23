import { createInertiaApp } from '@inertiajs/vue3';
const appName = import.meta.env.VITE_APP_NAME || 'Mac Deck';

/*
 * The service worker only caches the app shell, so the deck still paints when
 * the Mac is asleep. It needs a secure context: `http://localhost` is one,
 * which is why USB mode is the default (see MAC_DECK_PLAN.md section 10).
 */
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        void navigator.serviceWorker.register('/sw.js').catch(() => {
            // Not a secure context, or the browser refused. Nothing breaks.
        });
    });
}

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
});
