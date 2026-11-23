<script setup lang="ts">
defineProps<{
    options: { value: string; label: string }[];
    /** Lay out as a wrapping grid rather than one row. */
    wrap?: boolean;
}>();

const model = defineModel<string>({ required: true });
</script>

<template>
    <div
        class="gap-1 rounded-control border border-edge bg-surface p-1"
        :class="wrap ? 'grid grid-cols-3' : 'flex'"
    >
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            class="h-9 rounded-lg px-2 font-display text-xs font-semibold transition-colors duration-150"
            :class="
                model === option.value
                    ? 'bg-[#262a31] text-text'
                    : 'text-text-muted hover:text-text'
            "
            :aria-pressed="model === option.value"
            @click="model = option.value"
        >
            {{ option.label }}
        </button>
    </div>
</template>
