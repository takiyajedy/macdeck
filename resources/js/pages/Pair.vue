<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ArrowRight, Check, LayoutGrid } from 'lucide-vue-next';
import PinPad from '@/components/PinPad.vue';

const props = defineProps<{
    host: string;
    hasPin: boolean;
    attemptsLeft: number;
    paired: boolean;
}>();

const PIN_LENGTH = 4;

const pin = ref('');

const form = useForm({
    pin: '',
    remember: true,
    name: deviceName(),
});

const dots = computed(() =>
    Array.from({ length: PIN_LENGTH }, (_, i) => i < pin.value.length),
);

function submit(entered: string) {
    form.pin = entered;
    form.post('/pair', {
        onError: () => {
            pin.value = '';
        },
    });
}

/** A readable name for the paired-devices list, from the user agent. */
function deviceName(): string {
    const ua = navigator.userAgent;

    if (/Mi Pad|MiPad|Pad 5/i.test(ua)) return 'Mi Pad 5';
    if (/Android/i.test(ua)) return 'Android tablet';
    if (/iPad/i.test(ua)) return 'iPad';

    return 'Tablet';
}

// Constant, developer-authored strings — the only reason v-html is used
// below is the inline <code> and <strong> markup.
const steps = [
    'On the Mac, run <code>php artisan deck:serve</code> in Terminal. It prints a PIN.',
    'Type that PIN here. It lasts 10 minutes.',
    'Chrome menu → <strong>Add to Home screen</strong>, so the deck opens full screen.',
];
</script>

<template>
    <Head title="Pair this tablet" />

    <div class="grid min-h-dvh items-center px-deck-x py-deck-y">
        <div
            class="mx-auto grid w-full max-w-5xl gap-12 md:grid-cols-[1fr_440px]"
        >
            <!-- Explainer -->
            <div class="flex flex-col justify-center gap-6">
                <span
                    class="grid size-12 place-items-center rounded-tile bg-accent-tile"
                >
                    <LayoutGrid
                        class="size-6 text-accent"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                </span>

                <h1 class="font-display text-3xl leading-tight font-bold">
                    Connect this tablet to your MacBook
                </h1>

                <p class="max-w-md text-text-muted">
                    Anyone on this Wi-Fi can reach the deck, so it asks for a
                    PIN once. After that this tablet stays paired and the Mac
                    remembers it.
                </p>

                <ol class="flex max-w-md flex-col gap-4">
                    <li
                        v-for="(step, index) in steps"
                        :key="index"
                        class="flex gap-3 text-sm text-text-muted"
                    >
                        <span
                            class="grid size-6 shrink-0 place-items-center rounded-full border border-edge font-mono text-xs text-text-subtle"
                        >
                            {{ index + 1 }}
                        </span>
                        <span v-html="step" />
                    </li>
                </ol>
            </div>

            <!-- Keypad -->
            <div
                class="flex flex-col gap-5 rounded-key border border-edge bg-surface-2 p-7"
            >
                <div
                    class="flex items-center justify-between font-mono text-xs"
                >
                    <span class="text-text-subtle">Mac</span>
                    <span class="truncate text-text-muted">{{
                        props.host
                    }}</span>
                </div>

                <template v-if="!props.paired">
                    <div class="flex flex-col gap-3">
                        <span class="font-display text-sm font-semibold"
                            >Enter PIN</span
                        >
                        <div
                            class="flex gap-3"
                            role="status"
                            aria-label="PIN entry"
                        >
                            <span
                                v-for="(full, index) in dots"
                                :key="index"
                                class="size-3.5 rounded-full border transition-colors duration-200"
                                :class="
                                    full
                                        ? 'border-accent bg-accent'
                                        : 'border-edge bg-transparent'
                                "
                            />
                        </div>
                    </div>

                    <p
                        v-if="form.errors.pin"
                        class="font-mono text-xs text-danger"
                        aria-live="polite"
                    >
                        {{ form.errors.pin }}
                    </p>
                    <p
                        v-else-if="!props.hasPin"
                        class="font-mono text-xs text-text-subtle"
                    >
                        No PIN is active. Run
                        <code>php artisan deck:pin</code> on the Mac.
                    </p>

                    <PinPad
                        v-model="pin"
                        :length="PIN_LENGTH"
                        :disabled="form.processing"
                        @complete="submit"
                    />

                    <label
                        class="flex items-center gap-3 text-sm text-text-muted"
                    >
                        <input
                            v-model="form.remember"
                            type="checkbox"
                            class="size-4 accent-[#4c9aff]"
                        />
                        Remember this tablet
                    </label>
                </template>

                <!-- Paired -->
                <template v-else>
                    <div class="flex flex-col items-start gap-4 py-6">
                        <span
                            class="grid size-12 place-items-center rounded-full bg-success/15"
                        >
                            <Check
                                class="size-6 text-success"
                                :stroke-width="2"
                                aria-hidden="true"
                            />
                        </span>
                        <p class="font-display text-lg font-semibold">Paired</p>
                        <a
                            href="/"
                            class="flex h-12 items-center gap-2 rounded-control bg-accent px-5 font-display text-sm font-semibold text-[#06121f] transition-opacity duration-200 hover:opacity-90"
                        >
                            Open deck
                            <ArrowRight
                                class="size-4"
                                :stroke-width="2"
                                aria-hidden="true"
                            />
                        </a>
                    </div>
                </template>
            </div>
        </div>
    </div>
</template>
