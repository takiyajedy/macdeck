import { onScopeDispose, ref } from 'vue';

/**
 * Wall clock for the deck header, ticking on the minute boundary rather than
 * every second so the tablet stays idle between updates.
 */
export function useClock() {
    const time = ref(format(new Date()));
    let timer: ReturnType<typeof setTimeout> | undefined;

    const tick = () => {
        const now = new Date();
        time.value = format(now);

        // Line the next tick up with the next minute.
        const msToNextMinute =
            60_000 - (now.getSeconds() * 1000 + now.getMilliseconds());
        timer = setTimeout(tick, msToNextMinute + 50);
    };

    tick();

    onScopeDispose(() => clearTimeout(timer));

    return { time };
}

function format(date: Date): string {
    return date.toLocaleTimeString([], {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    });
}
