<script setup lang="ts">
import { computed } from 'vue';
import { Mic, MicOff, Volume2, VolumeX } from 'lucide-vue-next';
import type { DeckVolume, LastAction } from '@/types/deck';

const props = defineProps<{
    volume: DeckVolume;
    micMuted: boolean | undefined;
    lastAction: LastAction | null;
    pageName: string | null;
    filled: number;
    slots: number;
}>();

const level = computed(() => props.volume.level ?? 0);
const muted = computed(() => props.volume.muted === true);

const status = computed(() => {
    if (!props.lastAction) {
        return 'Ready — tap a key';
    }

    const { ok, label, message, durationMs } = props.lastAction;
    const head = ok ? `✓ ${label}` : `✗ ${label}`;

    return message
        ? `${head} — ${message}  ${durationMs} ms`
        : `${head}  ${durationMs} ms`;
});
</script>

<template>
    <footer
        class="flex h-15 shrink-0 items-center gap-6 rounded-control border border-edge bg-surface-2 px-5"
    >
        <!-- Output volume -->
        <div
            class="flex w-48 shrink-0 items-center gap-3"
            :title="`Output volume ${level}%`"
        >
            <component
                :is="muted ? VolumeX : Volume2"
                class="size-5 shrink-0"
                :class="muted ? 'text-danger' : 'text-text-muted'"
                :stroke-width="1.75"
                aria-hidden="true"
            />
            <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-edge">
                <div
                    class="h-full rounded-full transition-[width] duration-200"
                    :class="muted ? 'bg-text-subtle' : 'bg-accent'"
                    :style="{ width: `${level}%` }"
                />
            </div>
            <span
                class="w-10 shrink-0 text-right font-mono text-xs text-text-subtle"
            >
                {{ volume.level === null ? '—' : `${level}%` }}
            </span>
        </div>

        <!-- Last action -->
        <p
            class="min-w-0 flex-1 truncate text-center font-mono text-xs"
            :class="
                lastAction === null
                    ? 'text-text-subtle'
                    : lastAction.ok
                      ? 'text-success'
                      : 'text-danger'
            "
            aria-live="polite"
        >
            {{ status }}
        </p>

        <!-- Mic + page count -->
        <div class="flex shrink-0 items-center gap-4">
            <span
                class="flex items-center gap-2 rounded-full border px-3 py-1 font-mono text-xs"
                :class="
                    micMuted
                        ? 'border-toggle-on/50 bg-toggle-on-tile text-toggle-on-icon'
                        : 'border-edge text-text-muted'
                "
            >
                <component
                    :is="micMuted ? MicOff : Mic"
                    class="size-3.5"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
                {{ micMuted ? 'Mic off' : 'Mic on' }}
            </span>
            <span class="font-mono text-xs text-text-subtle">
                {{ pageName ?? '—' }} · {{ filled }}/{{ slots }}
            </span>
        </div>
    </footer>
</template>
