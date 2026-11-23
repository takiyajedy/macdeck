<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { LayoutGrid, Pencil, Settings } from 'lucide-vue-next';
import DeckFooter from '@/components/DeckFooter.vue';
import DeckKeyButton from '@/components/DeckKeyButton.vue';
import PageTabs from '@/components/PageTabs.vue';
import { useClock } from '@/composables/useClock';
import { useDeckRun } from '@/composables/useDeckRun';
import { useDeckSocket } from '@/composables/useDeckSocket';
import { useWakeLock } from '@/composables/useWakeLock';
import type {
    DeckConnection,
    DeckGrid,
    DeckKey,
    DeckPage,
    DeckVolume,
} from '@/types/deck';

const props = defineProps<{
    pages: DeckPage[];
    currentPage: DeckPage | null;
    slots: (DeckKey | null)[];
    grid: DeckGrid;
    states: Record<string, boolean>;
    volume: DeckVolume;
    connection: DeckConnection;
}>();

const { time } = useClock();
const {
    run,
    measureLatency,
    watchConnection,
    pending,
    failed,
    lastAction,
    latencyMs,
    connected,
} = useDeckRun();

// Keep the tablet awake while the deck is on screen.
useWakeLock();

/** Server state the deck updates in place as actions come back. */
const keys = ref<(DeckKey | null)[]>(
    props.slots.map((slot) => slot && { ...slot }),
);
const states = reactive<Record<string, boolean>>({ ...props.states });
const volume = reactive<DeckVolume>({ ...props.volume });

const filled = computed(() => keys.value.filter(Boolean).length);

const connectionLabel = computed(() => {
    if (!connected.value) {
        return props.connection.mode === 'usb'
            ? 'Disconnected — check cable'
            : 'Disconnected — check Wi-Fi';
    }

    return props.connection.mode === 'usb' ? 'USB' : 'Wi-Fi';
});

async function press(key: DeckKey) {
    const result = await run(key);

    if (!result?.ok) {
        return;
    }

    // Toggle keys come back with their new state, which also changes the
    // label and icon the key shows.
    if (typeof result.state === 'boolean' && key.toggle_key) {
        states[key.toggle_key] = result.state;
        applyToggle(key.toggle_key, result.state);
    }

    // Volume keys come back with a fresh reading from the Mac.
    if (result.volume) {
        Object.assign(volume, result.volume);
    }
}

/** Re-render every key bound to this state, in both directions. */
function applyToggle(toggleKey: string, on: boolean) {
    keys.value = keys.value.map((slot) => {
        if (!slot || slot.toggle_key !== toggleKey) {
            return slot;
        }

        return {
            ...slot,
            is_on: on,
            label: on ? slot.on_label : slot.off_label,
            icon: on ? slot.on_icon : slot.off_icon,
        };
    });
}

function addAt(position: number) {
    const page = props.currentPage?.id;
    window.location.href = `/edit?page=${page ?? ''}&slot=${position}`;
}

/*
 * Live updates: the Mac tells every open client when a state flips, the
 * volume moves, or the layout changes. Muting from the keyboard moves the key
 * here without anyone pressing it.
 */
const { live } = useDeckSocket(usePage().props.reverb ?? null, {
    state: ({ key, value }) => {
        states[key] = value;
        applyToggle(key, value);
    },
    volume: (reading) => Object.assign(volume, reading),
    buttons: () => router.reload({ only: ['slots', 'states', 'volume'] }),
});

onMounted(() => {
    void measureLatency();
    watchConnection();
});
</script>

<template>
    <Head :title="currentPage?.name ?? 'Deck'" />

    <div
        class="flex h-dvh flex-col gap-deck-gap overflow-hidden px-deck-x py-deck-y"
    >
        <!-- Header -->
        <header class="flex h-14 shrink-0 items-center gap-6">
            <div class="flex min-w-0 shrink-0 items-center gap-3">
                <span
                    class="grid size-11 shrink-0 place-items-center rounded-tile bg-accent-tile"
                >
                    <LayoutGrid
                        class="size-6 text-accent"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                </span>
                <span class="flex min-w-0 flex-col">
                    <span class="font-display text-lg leading-tight font-bold">
                        Mac Deck
                    </span>
                    <span class="flex items-center gap-1.5 font-mono text-xs">
                        <span
                            class="size-1.5 shrink-0 rounded-full"
                            :class="connected ? 'bg-success' : 'bg-danger'"
                            aria-hidden="true"
                        />
                        <span
                            class="truncate"
                            :class="
                                connected ? 'text-text-muted' : 'text-danger'
                            "
                        >
                            {{ connectionLabel }} · {{ connection.host
                            }}<template v-if="connected && latencyMs !== null">
                                · {{ latencyMs }} ms</template
                            >
                        </span>
                    </span>
                </span>
            </div>

            <div class="flex flex-1 justify-center">
                <PageTabs
                    :pages="pages"
                    :current-id="currentPage?.id ?? null"
                />
            </div>

            <div class="flex shrink-0 items-center gap-3">
                <span class="font-mono text-clock text-text-muted tabular-nums">
                    {{ time }}
                </span>
                <Link
                    :href="`/edit?page=${currentPage?.id ?? ''}`"
                    class="flex h-11 items-center gap-2 rounded-control border border-edge bg-surface px-4 font-display text-sm font-semibold text-text transition-colors duration-200 hover:border-accent/60"
                >
                    <Pencil
                        class="size-4"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                    Edit
                </Link>
                <button
                    type="button"
                    class="grid size-11 shrink-0 place-items-center rounded-control border border-edge bg-surface text-text-muted transition-colors duration-200 hover:border-accent/60 hover:text-text"
                    aria-label="Settings"
                >
                    <Settings
                        class="size-5"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                </button>
            </div>
        </header>

        <!-- Grid -->
        <div
            class="grid min-h-0 flex-1 gap-grid-gap"
            :style="{
                gridTemplateColumns: `repeat(${grid.cols}, minmax(0, 1fr))`,
                gridTemplateRows: `repeat(${grid.rows}, minmax(0, 1fr))`,
            }"
        >
            <DeckKeyButton
                v-for="(key, position) in keys"
                :key="key?.id ?? `empty-${position}`"
                :deck-key="key"
                :position="position"
                :pending="key ? pending.has(key.id) : false"
                :failed="key ? failed.has(key.id) : false"
                @press="press"
                @add="addAt"
            />
        </div>

        <DeckFooter
            :volume="volume"
            :mic-muted="states.mic_muted"
            :last-action="lastAction"
            :page-name="currentPage?.name ?? null"
            :filled="filled"
            :slots="keys.length"
        />
    </div>
</template>
