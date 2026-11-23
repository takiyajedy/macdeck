<script setup lang="ts">
import { Plus } from 'lucide-vue-next';
import KeyIcon from '@/components/KeyIcon.vue';
import type { DeckKey } from '@/types/deck';

const props = defineProps<{
    deckKey: DeckKey | null;
    position: number;
    pending?: boolean;
    failed?: boolean;
}>();

const emit = defineEmits<{
    press: [key: DeckKey];
    add: [position: number];
}>();

function activate() {
    if (props.deckKey) {
        emit('press', props.deckKey);
    } else {
        emit('add', props.position);
    }
}
</script>

<template>
    <!-- Empty slot -->
    <button
        v-if="!deckKey"
        type="button"
        class="flex deck-key-surface flex-col items-center justify-center gap-2 rounded-key border-2 border-dashed border-edge text-text-subtle transition-[color,border-color,transform] duration-200 hover:border-accent/60 hover:text-text-muted focus-visible:border-accent focus-visible:outline-none active:scale-[0.96]"
        @click="activate"
    >
        <Plus class="size-5" :stroke-width="1.75" aria-hidden="true" />
        <span class="font-mono text-xs">Add button</span>
    </button>

    <!-- A key -->
    <button
        v-else
        type="button"
        class="relative flex deck-key-surface flex-col justify-between overflow-hidden rounded-key border bg-surface p-key-pad text-left transition-[transform,border-color] duration-200 hover:border-accent/50 focus-visible:border-accent focus-visible:outline-none active:scale-[0.96]"
        :class="[
            failed
                ? 'border-danger'
                : deckKey.is_on
                  ? 'border-toggle-on'
                  : 'border-edge',
            pending ? 'scale-[0.96] border-accent' : '',
        ]"
        :aria-pressed="deckKey.is_toggle ? deckKey.is_on : undefined"
        @click="activate"
    >
        <span
            v-if="deckKey.is_on"
            class="absolute top-3 right-3 rounded-full bg-toggle-on-tile px-2 py-0.5 font-mono text-[10px] leading-4 font-medium tracking-wide text-toggle-on-icon"
        >
            ON
        </span>

        <KeyIcon
            :icon="deckKey.icon"
            :icon-url="deckKey.icon_url"
            :label="deckKey.label"
            :on="deckKey.is_on"
        />

        <span class="flex min-w-0 flex-col gap-0.5">
            <span
                class="truncate font-display text-key-label font-semibold text-text"
            >
                {{ deckKey.label }}
            </span>
            <span class="truncate font-mono text-xs text-text-muted">
                {{ deckKey.action_label }}
            </span>
        </span>
    </button>
</template>
