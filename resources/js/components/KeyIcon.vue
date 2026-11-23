<script setup lang="ts">
import { computed } from 'vue';
import { resolveIcon } from '@/lib/icons';

const props = defineProps<{
    /** Line-icon name from `buttons.icon`. */
    icon: string | null;
    /** Extracted app icon or upload, which replaces the tinted tile. */
    iconUrl: string | null;
    label: string;
    on?: boolean;
}>();

const component = computed(() => resolveIcon(props.icon));
</script>

<template>
    <!--
        A real app icon has its own shape and colour, so it sits on the key with
        no tile behind it. A line icon gets the tinted tile.
    -->
    <img
        v-if="iconUrl"
        :src="iconUrl"
        :alt="label"
        class="size-tile object-contain"
        draggable="false"
    />
    <span
        v-else
        class="grid size-tile place-items-center rounded-tile transition-colors duration-200"
        :class="on ? 'bg-toggle-on-tile' : 'bg-accent-tile'"
    >
        <component
            :is="component"
            class="size-tile-icon"
            :class="on ? 'text-toggle-on-icon' : 'text-accent'"
            :stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true"
        />
    </span>
</template>
