<script setup lang="ts">
import { computed, ref } from 'vue';
import { deckIcons, iconNames } from '@/lib/icons';

const model = defineModel<string | null>({ required: true });

const search = ref('');

const shown = computed(() => {
    const term = search.value.trim().toLowerCase();
    const names = term ? iconNames.filter((n) => n.includes(term)) : iconNames;

    return names;
});
</script>

<template>
    <div class="flex flex-col gap-2">
        <input
            v-model="search"
            type="search"
            placeholder="Search icons"
            class="h-9 rounded-control border border-edge bg-surface px-3 font-mono text-xs text-text placeholder:text-text-subtle focus:border-accent focus:outline-none"
        />
        <div
            class="grid max-h-44 grid-cols-8 gap-1.5 overflow-y-auto rounded-control border border-edge bg-surface p-2"
        >
            <button
                v-for="name in shown"
                :key="name"
                type="button"
                class="grid size-9 place-items-center rounded-lg border transition-colors duration-150"
                :class="
                    model === name
                        ? 'border-accent bg-accent-tile text-accent'
                        : 'border-transparent text-text-muted hover:border-edge hover:text-text'
                "
                :title="name"
                :aria-label="name"
                :aria-pressed="model === name"
                @click="model = name"
            >
                <component
                    :is="deckIcons[name]"
                    class="size-4.5"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
            </button>
            <p
                v-if="shown.length === 0"
                class="col-span-8 py-3 text-center font-mono text-xs text-text-subtle"
            >
                No icon matches “{{ search }}”
            </p>
        </div>
    </div>
</template>
