<script setup lang="ts">
import { Delete } from 'lucide-vue-next';

const props = defineProps<{
    length: number;
    disabled?: boolean;
}>();

const model = defineModel<string>({ required: true });

const emit = defineEmits<{ complete: [pin: string] }>();

const keys = ['1', '2', '3', '4', '5', '6', '7', '8', '9'];

function press(digit: string) {
    if (props.disabled || model.value.length >= props.length) {
        return;
    }

    model.value += digit;

    if (model.value.length === props.length) {
        emit('complete', model.value);
    }
}

function backspace() {
    model.value = model.value.slice(0, -1);
}

function clear() {
    model.value = '';
}
</script>

<template>
    <div class="grid grid-cols-3 gap-3">
        <button
            v-for="digit in keys"
            :key="digit"
            type="button"
            class="h-16 deck-key-surface rounded-control border border-edge bg-surface font-display text-xl font-semibold text-text transition-colors duration-200 hover:border-accent/60 focus-visible:border-accent focus-visible:outline-none active:scale-[0.96] disabled:opacity-40"
            :disabled="disabled"
            @click="press(digit)"
        >
            {{ digit }}
        </button>

        <button
            type="button"
            class="h-16 deck-key-surface rounded-control border border-edge bg-surface-2 font-mono text-xs text-text-muted transition-colors duration-200 hover:border-accent/60 hover:text-text focus-visible:border-accent focus-visible:outline-none active:scale-[0.96] disabled:opacity-40"
            :disabled="disabled"
            @click="clear"
        >
            Clear
        </button>
        <button
            type="button"
            class="h-16 deck-key-surface rounded-control border border-edge bg-surface font-display text-xl font-semibold text-text transition-colors duration-200 hover:border-accent/60 focus-visible:border-accent focus-visible:outline-none active:scale-[0.96] disabled:opacity-40"
            :disabled="disabled"
            @click="press('0')"
        >
            0
        </button>
        <button
            type="button"
            class="grid h-16 deck-key-surface place-items-center rounded-control border border-edge bg-surface-2 text-text-muted transition-colors duration-200 hover:border-accent/60 hover:text-text focus-visible:border-accent focus-visible:outline-none active:scale-[0.96] disabled:opacity-40"
            :disabled="disabled"
            aria-label="Delete"
            @click="backspace"
        >
            <Delete class="size-5" :stroke-width="1.75" aria-hidden="true" />
        </button>
    </div>
</template>
