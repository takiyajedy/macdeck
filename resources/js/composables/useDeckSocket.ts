import { onBeforeUnmount, ref } from 'vue';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import type { ReverbConfig } from '@/types/global';

type Handlers = {
    state: (payload: { key: string; value: boolean }) => void;
    volume: (payload: { level: number | null; muted: boolean | null }) => void;
    buttons: (payload: { page_id: number | null }) => void;
};

/**
 * Live updates from the Mac.
 *
 * The deck works without this — every press already answers with its own
 * result — so a socket that never connects degrades to the state the page was
 * served with rather than breaking anything.
 */
export function useDeckSocket(config: ReverbConfig | null, handlers: Handlers) {
    const live = ref(false);

    if (!config?.key) {
        return { live };
    }

    window.Pusher = Pusher;

    const echo = new Echo({
        broadcaster: 'reverb',
        key: config.key,
        // Taken from the page, not the build: USB serves the deck on localhost
        // and LAN on the Mac's address, and one bundle has to suit both.
        wsHost: window.location.hostname,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: config.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
    });

    const channel = echo.channel('deck');

    channel.listen('.deck.state', handlers.state);
    channel.listen('.deck.volume', handlers.volume);
    channel.listen('.deck.buttons', handlers.buttons);

    const connection = echo.connector.pusher.connection;
    connection.bind('connected', () => (live.value = true));
    connection.bind('disconnected', () => (live.value = false));
    connection.bind('unavailable', () => (live.value = false));

    onBeforeUnmount(() => {
        echo.leave('deck');
        echo.disconnect();
    });

    return { live };
}
