import { onScopeDispose, reactive, ref } from 'vue';
import type { DeckKey, LastAction, RunResult } from '@/types/deck';

/**
 * Pressing keys.
 *
 * The press is acknowledged on the tablet the moment it happens; the result
 * from the Mac fills in the footer and any toggle state when it arrives. The
 * request carries nothing but the key's id.
 */
export function useDeckRun() {
    /** Ids currently mid-flight, so a key can show it is working. */
    const pending = reactive(new Set<number>());

    /** Ids whose last run failed, for the red flash. */
    const failed = reactive(new Set<number>());

    const lastAction = ref<LastAction | null>(null);
    const latencyMs = ref<number | null>(null);
    const connected = ref(true);

    async function run(key: DeckKey): Promise<RunResult | null> {
        pending.add(key.id);
        failed.delete(key.id);

        const startedAt = performance.now();

        try {
            const response = await fetch(`/buttons/${key.id}/run`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken(),
                },
            });

            latencyMs.value = Math.round(performance.now() - startedAt);
            connected.value = true;

            const result = (await response.json()) as RunResult;

            if (!result.ok) {
                failed.add(key.id);
            }

            lastAction.value = {
                ok: result.ok,
                label: key.label,
                message: firstLine(result.output),
                durationMs: result.duration_ms ?? latencyMs.value,
            };

            return result;
        } catch {
            connected.value = false;
            failed.add(key.id);
            lastAction.value = {
                ok: false,
                label: key.label,
                message: 'No answer from the Mac',
                durationMs: Math.round(performance.now() - startedAt),
            };

            return null;
        } finally {
            pending.delete(key.id);
        }
    }

    /** Round-trip time to the Mac, without running anything. */
    async function measureLatency(): Promise<void> {
        const startedAt = performance.now();

        try {
            await fetch('/up', {
                credentials: 'same-origin',
                cache: 'no-store',
            });
            latencyMs.value = Math.round(performance.now() - startedAt);
            connected.value = true;
        } catch {
            connected.value = false;
        }
    }

    /**
     * Keep probing the Mac on a timer, whether or not the last press worked.
     *
     * Only probing once a press has already failed would leave an idle deck
     * claiming it is connected long after the cable came out — the header has
     * to tell the truth before you reach for a key, not after.
     */
    function watchConnection(everyMs = 2000) {
        const timer = setInterval(() => void measureLatency(), everyMs);

        onScopeDispose(() => clearInterval(timer));
    }

    return {
        run,
        measureLatency,
        watchConnection,
        pending,
        failed,
        lastAction,
        latencyMs,
        connected,
    };
}

function csrfToken(): string {
    return (
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? ''
    );
}

/** Command output can be long; the footer gets one readable line. */
function firstLine(output: string): string {
    const line = output.split('\n').find((part) => part.trim() !== '') ?? '';

    return line.trim().length > 90
        ? `${line.trim().slice(0, 89)}…`
        : line.trim();
}
