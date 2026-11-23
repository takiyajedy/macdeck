<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, Pencil } from 'lucide-vue-next';

const props = defineProps<{
    pageId: number | null;
    slot: number | null;
}>();
</script>

<template>
    <Head title="Edit layout" />

    <div class="grid h-dvh place-items-center px-deck-x py-deck-y">
        <div
            class="flex max-w-md flex-col items-start gap-4 rounded-key border border-edge bg-surface p-8"
        >
            <span
                class="grid size-11 place-items-center rounded-tile bg-accent-tile"
            >
                <Pencil
                    class="size-6 text-accent"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
            </span>
            <h1 class="font-display text-xl font-bold">Editing layout</h1>
            <p class="text-sm text-text-muted">
                The layout editor lands in phase 5: drag to reorder, edit a
                key's label, icon and action, and test it on the Mac.
                <template v-if="props.slot !== null">
                    You picked slot {{ props.slot + 1 }}.
                </template>
            </p>
            <Link
                :href="props.pageId ? `/?page=${props.pageId}` : '/'"
                class="flex h-11 items-center gap-2 rounded-control border border-edge bg-surface-2 px-4 font-display text-sm font-semibold transition-colors duration-200 hover:border-accent/60"
            >
                Back to the deck
                <ArrowRight
                    class="size-4"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
            </Link>
        </div>
    </div>
</template>
