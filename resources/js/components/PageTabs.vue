<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { DeckPage } from '@/types/deck';

defineProps<{
    pages: DeckPage[];
    currentId: number | null;
}>();
</script>

<template>
    <nav
        class="flex h-11 items-center gap-1 rounded-control border border-edge bg-surface-2 p-1"
        aria-label="Deck pages"
    >
        <Link
            v-for="page in pages"
            :key="page.id"
            :href="`/?page=${page.id}`"
            preserve-scroll
            class="flex h-full min-w-16 items-center justify-center rounded-lg px-4 font-display text-sm font-semibold transition-colors duration-200"
            :class="
                page.id === currentId
                    ? 'bg-[#262a31] text-text'
                    : 'text-text-muted hover:text-text'
            "
            :aria-current="page.id === currentId ? 'page' : undefined"
        >
            {{ page.name }}
        </Link>
    </nav>
</template>
