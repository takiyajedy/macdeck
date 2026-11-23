<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { GripVertical, Plus } from 'lucide-vue-next';
import draggable from 'vuedraggable';
import EditPanel from '@/components/EditPanel.vue';
import KeyIcon from '@/components/KeyIcon.vue';
import PageTabs from '@/components/PageTabs.vue';
import type {
    ActionTypeOption,
    DeckGrid,
    DeckPage,
    EditKey,
} from '@/types/deck';

const props = defineProps<{
    pages: DeckPage[];
    currentPage: DeckPage | null;
    slots: (EditKey | null)[];
    grid: DeckGrid;
    selected: number | null;
    actionTypes: ActionTypeOption[];
    scripts: string[];
    states: string[];
    modifiers: string[];
    mediaCommands: string[];
    canSendSystemEvents: boolean;
    deckUrl: string;
    errors: Record<string, string>;
}>();

/**
 * Each slot carries an id of its own. vuedraggable needs one key per item and
 * an empty slot is just `null`, so the grid works on wrappers rather than on
 * the raw array.
 */
type Slot = { uid: string; button: EditKey | null };

function toSlots(source: (EditKey | null)[]): Slot[] {
    return source.map((button, index) => ({
        uid: button ? `b${button.id}` : `e${index}`,
        button,
    }));
}

/**
 * Not named `slots`: that collides with the prop of the same name in the
 * template scope, and the grid would bind to the raw prop array instead.
 */
const gridSlots = ref<Slot[]>(toSlots(props.slots));
const selectedPosition = ref<number | null>(props.selected);

watch(
    () => props.slots,
    (next) => {
        gridSlots.value = toSlots(next);
    },
);

const selectedKey = computed<EditKey | null>(
    () =>
        gridSlots.value.find(
            (slot) => slot.button?.position === selectedPosition.value,
        )?.button ?? null,
);

const filled = computed(
    () => gridSlots.value.filter((slot) => slot.button).length,
);

function select(index: number) {
    const slot = gridSlots.value[index];
    selectedPosition.value = slot.button ? slot.button.position : index;
}

/**
 * SortableJS has already moved the array; positions follow from the new index.
 * Empty slots take part, so a key dragged onto one lands there and the rest
 * shift along.
 */
function persistOrder() {
    if (!props.currentPage) {
        return;
    }

    const order = gridSlots.value
        .map((slot, index) =>
            slot.button ? { id: slot.button.id, position: index } : null,
        )
        .filter((row): row is { id: number; position: number } => row !== null);

    // Keep the selection on the key, not the slot it used to sit in.
    const selectedId = selectedKey.value?.id;

    if (selectedId !== undefined) {
        const moved = gridSlots.value.findIndex(
            (slot) => slot.button?.id === selectedId,
        );

        if (moved !== -1) {
            selectedPosition.value = moved;
        }
    }

    router.post(
        `/pages/${props.currentPage.id}/reorder`,
        { buttons: order },
        { preserveScroll: true, preserveState: true },
    );
}

function addPage() {
    const name = window.prompt('Name for the new page');

    if (name?.trim()) {
        router.post('/pages', { name: name.trim() }, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Edit layout" />

    <div class="flex h-dvh overflow-hidden">
        <!-- Grid -->
        <div
            class="flex min-w-0 flex-1 flex-col gap-deck-gap px-deck-x py-deck-y"
        >
            <header class="flex h-14 shrink-0 items-center gap-6">
                <div class="flex min-w-0 flex-col">
                    <span class="font-display text-lg leading-tight font-bold">
                        Editing layout
                    </span>
                    <span class="truncate font-mono text-xs text-text-muted">
                        Page: {{ currentPage?.name ?? '—' }} ·
                        {{ grid.cols }}×{{ grid.rows }} · {{ filled }}/{{
                            gridSlots.length
                        }}
                    </span>
                </div>

                <div class="flex flex-1 justify-center">
                    <PageTabs
                        :pages="pages"
                        :current-id="currentPage?.id ?? null"
                        base="/edit"
                    />
                </div>

                <div class="flex shrink-0 items-center gap-3">
                    <button
                        type="button"
                        class="h-11 rounded-control border border-edge bg-surface px-4 font-display text-sm font-semibold text-text transition-colors duration-150 hover:border-accent/60"
                        @click="addPage"
                    >
                        New page
                    </button>
                    <Link
                        :href="currentPage ? `/?page=${currentPage.id}` : '/'"
                        class="flex h-11 items-center rounded-control bg-accent px-5 font-display text-sm font-semibold text-[#06121f] transition-opacity duration-150 hover:opacity-90"
                    >
                        Done
                    </Link>
                </div>
            </header>

            <p class="shrink-0 font-mono text-xs text-text-subtle">
                Drag a key by its handle to reorder · tap to edit · changes save
                to your Mac instantly
            </p>

            <draggable
                v-model="gridSlots"
                item-key="uid"
                handle=".drag-handle"
                :animation="150"
                ghost-class="opacity-40"
                class="grid min-h-0 flex-1 gap-grid-gap"
                :style="{
                    gridTemplateColumns: `repeat(${grid.cols}, minmax(0, 1fr))`,
                    gridTemplateRows: `repeat(${grid.rows}, minmax(0, 1fr))`,
                }"
                @end="persistOrder"
            >
                <template
                    #item="{ element, index }: { element: Slot; index: number }"
                >
                    <div class="min-h-0">
                        <!-- Empty slot -->
                        <button
                            v-if="!element.button"
                            type="button"
                            class="flex size-full flex-col items-center justify-center gap-2 rounded-key border-2 border-dashed transition-colors duration-150"
                            :class="
                                selectedPosition === index && !selectedKey
                                    ? 'border-accent text-accent shadow-[0_0_0_4px_rgba(76,154,255,0.18)]'
                                    : 'border-edge text-text-subtle hover:border-accent/60'
                            "
                            @click="select(index)"
                        >
                            <Plus
                                class="size-5"
                                :stroke-width="1.75"
                                aria-hidden="true"
                            />
                            <span class="font-mono text-xs">Add button</span>
                        </button>

                        <!-- A key -->
                        <button
                            v-else
                            type="button"
                            class="relative flex size-full flex-col justify-between overflow-hidden rounded-key border bg-surface p-key-pad text-left transition-[border-color,box-shadow] duration-150"
                            :class="
                                selectedKey?.id === element.button.id
                                    ? 'border-2 border-accent shadow-[0_0_0_4px_rgba(76,154,255,0.18)]'
                                    : 'border-edge hover:border-accent/50'
                            "
                            @click="select(index)"
                        >
                            <span
                                class="drag-handle absolute top-2 right-2 cursor-grab touch-none p-1 text-text-subtle active:cursor-grabbing"
                                aria-label="Drag to reorder"
                                @click.stop
                            >
                                <GripVertical
                                    class="size-4"
                                    :stroke-width="1.75"
                                    aria-hidden="true"
                                />
                            </span>

                            <KeyIcon
                                :icon="element.button.icon"
                                :icon-url="element.button.icon_url"
                                :label="element.button.label"
                            />

                            <span class="flex min-w-0 flex-col gap-0.5">
                                <span
                                    class="truncate font-display text-key-label font-semibold text-text"
                                >
                                    {{ element.button.label }}
                                </span>
                                <span
                                    class="truncate font-mono text-xs text-text-muted"
                                >
                                    {{ element.button.action_label }}
                                </span>
                            </span>
                        </button>
                    </div>
                </template>
            </draggable>
        </div>

        <EditPanel
            :deck-key="selectedKey"
            :position="selectedPosition"
            :page-id="currentPage?.id ?? null"
            :action-types="actionTypes"
            :scripts="scripts"
            :states="states"
            :modifiers="modifiers"
            :media-commands="mediaCommands"
            :can-send-system-events="canSendSystemEvents"
            :deck-url="deckUrl"
            :errors="errors"
            @removed="selectedPosition = null"
        />
    </div>
</template>
