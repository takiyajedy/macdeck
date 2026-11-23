import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Keeps the tablet's screen on while the deck is open.
 *
 * The lock is dropped by the browser whenever the page is hidden — switching
 * apps, locking the tablet — so it is taken again when the page comes back.
 * Needs a secure context, which `http://localhost` counts as, and that is one
 * of the reasons USB mode is the default.
 */
export function useWakeLock() {
    const held = ref(false);
    let sentinel: WakeLockSentinel | null = null;

    async function request() {
        if (
            !('wakeLock' in navigator) ||
            document.visibilityState !== 'visible'
        ) {
            return;
        }

        try {
            sentinel = await navigator.wakeLock.request('screen');
            held.value = true;
            sentinel.addEventListener('release', () => {
                held.value = false;
            });
        } catch {
            // Refused (battery saver, no permission). The deck still works.
            held.value = false;
        }
    }

    function onVisibilityChange() {
        if (document.visibilityState === 'visible') {
            void request();
        }
    }

    onMounted(() => {
        void request();
        document.addEventListener('visibilitychange', onVisibilityChange);
    });

    onBeforeUnmount(() => {
        document.removeEventListener('visibilitychange', onVisibilityChange);
        void sentinel?.release();
        sentinel = null;
    });

    return { held };
}
