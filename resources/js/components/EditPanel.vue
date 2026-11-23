<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { CirclePlay, Trash2, Upload } from 'lucide-vue-next';
import IconPicker from '@/components/IconPicker.vue';
import KeyIcon from '@/components/KeyIcon.vue';
import SegmentedControl from '@/components/SegmentedControl.vue';
import type {
    ActionPayload,
    ActionTypeOption,
    EditKey,
    RunResult,
} from '@/types/deck';

const props = defineProps<{
    deckKey: EditKey | null;
    /** Slot chosen on the grid, used when creating a key. */
    position: number | null;
    pageId: number | null;
    actionTypes: ActionTypeOption[];
    scripts: string[];
    states: string[];
    modifiers: string[];
    mediaCommands: string[];
    canSendSystemEvents: boolean;
    deckUrl: string;
    errors: Record<string, string>;
}>();

const emit = defineEmits<{ removed: [] }>();

type Form = {
    label: string;
    action_type: string;
    payload: ActionPayload;
    icon: string | null;
    icon_source: 'auto' | 'line' | 'upload';
    toggle_key: string | null;
    on_label: string | null;
    on_icon: string | null;
};

const form = ref<Form>(blank());
const saving = ref(false);
const testResult = ref<RunResult | null>(null);
const uploadInput = ref<HTMLInputElement | null>(null);

/** Set while the panel is loading a key, so the watcher does not autosave it. */
let loading = false;

function blank(): Form {
    return {
        label: '',
        action_type: 'app',
        payload: {},
        icon: 'circle',
        icon_source: 'auto',
        toggle_key: null,
        on_label: null,
        on_icon: null,
    };
}

watch(
    () => props.deckKey,
    (key) => {
        loading = true;
        testResult.value = null;
        form.value = key
            ? {
                  label: key.label,
                  action_type: key.action_type,
                  payload: { ...key.payload },
                  icon: key.icon,
                  icon_source: key.icon_source,
                  toggle_key: key.toggle_key,
                  on_label: key.on_label,
                  on_icon: key.on_icon,
              }
            : blank();
        queueMicrotask(() => {
            loading = false;
        });
    },
    { immediate: true },
);

const isNew = computed(() => props.deckKey === null);

const target = computed({
    get: () =>
        (form.value.payload[targetField.value] as string | undefined) ?? '',
    set: (value: string) => {
        form.value.payload = { [targetField.value]: value };
    },
});

const targetField = computed(
    () =>
        ({
            app: 'app',
            url: 'url',
            shortcut: 'name',
            script: 'path',
            keystroke: 'key',
            osascript: 'script',
            media: 'command',
        })[form.value.action_type] ?? 'app',
);

const targetLabel = computed(
    () =>
        ({
            app: 'App name',
            url: 'URL',
            shortcut: 'Shortcut name',
            script: 'Script',
            keystroke: 'Key',
            osascript: 'AppleScript',
            media: 'Media command',
        })[form.value.action_type] ?? 'Target',
);

const targetPlaceholder = computed(
    () =>
        ({
            app: 'Visual Studio Code',
            url: 'https://example.com',
            shortcut: 'Toggle Focus',
            keystroke: '4, a, escape, f5…',
            osascript: 'tell application "Finder" to activate',
        })[form.value.action_type] ?? '',
);

const chosenModifiers = computed<string[]>(
    () => (form.value.payload.modifiers as string[] | null) ?? [],
);

function toggleModifier(modifier: string) {
    const current = new Set(chosenModifiers.value);

    if (current.has(modifier)) {
        current.delete(modifier);
    } else {
        current.add(modifier);
    }
    form.value.payload = {
        ...form.value.payload,
        modifiers: [...current],
    };
}

/** Autosave an existing key; a new slot waits for the Add button. */
let timer: ReturnType<typeof setTimeout> | undefined;

watch(
    form,
    () => {
        if (loading || isNew.value || !props.deckKey) {
            return;
        }

        clearTimeout(timer);
        timer = setTimeout(save, 400);
    },
    { deep: true },
);

function save() {
    if (!props.deckKey) {
        return;
    }

    saving.value = true;
    router.patch(
        `/buttons/${props.deckKey.id}`,
        { ...form.value },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                saving.value = false;
            },
        },
    );
}

function create() {
    if (props.position === null || props.pageId === null) {
        return;
    }

    saving.value = true;
    router.post(
        '/buttons',
        { ...form.value, page_id: props.pageId, position: props.position },
        {
            preserveScroll: true,
            onFinish: () => {
                saving.value = false;
            },
        },
    );
}

function remove() {
    if (!props.deckKey) {
        return;
    }

    router.delete(`/buttons/${props.deckKey.id}`, {
        preserveScroll: true,
        onSuccess: () => emit('removed'),
    });
}

async function test() {
    if (!props.deckKey) {
        return;
    }

    testResult.value = null;

    const response = await fetch(`/buttons/${props.deckKey.id}/test`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN':
                document
                    .querySelector('meta[name="csrf-token"]')
                    ?.getAttribute('content') ?? '',
        },
    });

    testResult.value = (await response.json()) as RunResult;
}

function upload(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (!file || !props.deckKey) {
        return;
    }

    router.post(
        `/buttons/${props.deckKey.id}/icon`,
        { icon: file },
        { preserveScroll: true, forceFormData: true },
    );
}

const iconSources = [
    { value: 'auto', label: 'From app' },
    { value: 'line', label: 'Line icon' },
    { value: 'upload', label: 'Upload' },
];
</script>

<template>
    <aside
        class="flex w-96 shrink-0 flex-col gap-5 overflow-y-auto border-l border-edge bg-[#111316] p-6"
    >
        <p v-if="position === null && !deckKey" class="text-sm text-text-muted">
            Tap a key to edit it, or an empty slot to add one.
        </p>

        <template v-else>
            <!-- Preview -->
            <div class="flex items-center gap-4">
                <span
                    class="grid size-16 shrink-0 place-items-center rounded-key border border-edge bg-surface"
                >
                    <KeyIcon
                        :icon="form.icon"
                        :icon-url="deckKey?.icon_url ?? null"
                        :label="form.label"
                    />
                </span>
                <span class="flex min-w-0 flex-col">
                    <span class="truncate font-display text-base font-semibold">
                        {{ form.label || (isNew ? 'New key' : '—') }}
                    </span>
                    <span class="font-mono text-xs text-text-subtle">
                        slot {{ (deckKey?.position ?? position ?? 0) + 1 }} ·
                        {{
                            saving
                                ? 'saving…'
                                : isNew
                                  ? 'not added yet'
                                  : 'saved'
                        }}
                    </span>
                </span>
            </div>

            <!-- Label -->
            <label class="flex flex-col gap-2">
                <span class="font-display text-xs font-semibold text-text-muted"
                    >Label</span
                >
                <input
                    v-model="form.label"
                    type="text"
                    maxlength="60"
                    class="h-10 rounded-control border border-edge bg-surface px-3 text-sm text-text focus:border-accent focus:outline-none"
                />
            </label>
            <p v-if="errors.label" class="-mt-3 font-mono text-xs text-danger">
                {{ errors.label }}
            </p>

            <!-- Icon -->
            <div class="flex flex-col gap-2">
                <span class="font-display text-xs font-semibold text-text-muted"
                    >Icon</span
                >
                <SegmentedControl
                    v-model="form.icon_source"
                    :options="iconSources"
                />

                <IconPicker
                    v-if="form.icon_source === 'line'"
                    v-model="form.icon"
                />

                <p
                    v-else-if="form.icon_source === 'auto'"
                    class="font-mono text-xs text-text-subtle"
                >
                    Taken from the installed app. Falls back to the line icon
                    when the app is not installed.
                </p>

                <template v-else>
                    <button
                        type="button"
                        class="flex h-10 items-center justify-center gap-2 rounded-control border border-edge bg-surface font-display text-xs font-semibold text-text-muted transition-colors duration-150 hover:border-accent/60 hover:text-text disabled:opacity-40"
                        :disabled="isNew"
                        @click="uploadInput?.click()"
                    >
                        <Upload
                            class="size-4"
                            :stroke-width="1.75"
                            aria-hidden="true"
                        />
                        Choose a png, webp or svg
                    </button>
                    <input
                        ref="uploadInput"
                        type="file"
                        accept="image/png,image/webp,image/svg+xml"
                        class="hidden"
                        @change="upload"
                    />
                    <p v-if="errors.icon" class="font-mono text-xs text-danger">
                        {{ errors.icon }}
                    </p>
                </template>
            </div>

            <!-- Action -->
            <div class="flex flex-col gap-2">
                <span class="font-display text-xs font-semibold text-text-muted"
                    >Action</span
                >
                <SegmentedControl
                    v-model="form.action_type"
                    wrap
                    :options="
                        actionTypes.map((t) => ({
                            value: t.value,
                            label: t.label,
                        }))
                    "
                />
            </div>

            <!-- Target -->
            <div class="flex flex-col gap-2">
                <span
                    class="font-display text-xs font-semibold text-text-muted"
                >
                    {{ targetLabel }}
                </span>

                <select
                    v-if="form.action_type === 'script'"
                    v-model="target"
                    class="h-10 rounded-control border border-edge bg-surface px-3 font-mono text-xs text-text focus:border-accent focus:outline-none"
                >
                    <option value="">Pick a script…</option>
                    <option
                        v-for="script in scripts"
                        :key="script"
                        :value="script"
                    >
                        {{ script }}
                    </option>
                </select>

                <select
                    v-else-if="form.action_type === 'media'"
                    v-model="target"
                    class="h-10 rounded-control border border-edge bg-surface px-3 font-mono text-xs text-text focus:border-accent focus:outline-none"
                >
                    <option value="">Pick a command…</option>
                    <option
                        v-for="command in mediaCommands"
                        :key="command"
                        :value="command"
                    >
                        {{ command }}
                    </option>
                </select>

                <textarea
                    v-else-if="form.action_type === 'osascript'"
                    v-model="target"
                    rows="4"
                    :placeholder="targetPlaceholder"
                    class="rounded-control border border-edge bg-surface p-3 font-mono text-xs text-text placeholder:text-text-subtle focus:border-accent focus:outline-none"
                />

                <input
                    v-else
                    v-model="target"
                    type="text"
                    :placeholder="targetPlaceholder"
                    class="h-10 rounded-control border border-edge bg-surface px-3 text-sm text-text placeholder:text-text-subtle focus:border-accent focus:outline-none"
                />

                <!-- Modifier keys -->
                <div
                    v-if="form.action_type === 'keystroke'"
                    class="flex flex-wrap gap-1.5"
                >
                    <button
                        v-for="modifier in modifiers"
                        :key="modifier"
                        type="button"
                        class="h-8 rounded-lg border px-3 font-mono text-xs transition-colors duration-150"
                        :class="
                            chosenModifiers.includes(modifier)
                                ? 'border-accent bg-accent-tile text-accent'
                                : 'border-edge text-text-muted hover:text-text'
                        "
                        :aria-pressed="chosenModifiers.includes(modifier)"
                        @click="toggleModifier(modifier)"
                    >
                        {{ modifier }}
                    </button>
                </div>

                <p v-if="errors.payload" class="font-mono text-xs text-danger">
                    {{ errors.payload }}
                </p>
            </div>

            <!-- Toggle binding -->
            <label class="flex flex-col gap-2">
                <span
                    class="font-display text-xs font-semibold text-text-muted"
                >
                    Toggle state (optional)
                </span>
                <select
                    v-model="form.toggle_key"
                    class="h-10 rounded-control border border-edge bg-surface px-3 font-mono text-xs text-text focus:border-accent focus:outline-none"
                >
                    <option :value="null">Not a toggle</option>
                    <option v-for="state in states" :key="state" :value="state">
                        {{ state }}
                    </option>
                </select>
            </label>

            <!-- Command preview -->
            <div v-if="deckKey" class="flex flex-col gap-2">
                <span
                    class="font-display text-xs font-semibold text-text-muted"
                >
                    Runs on the Mac
                </span>
                <code
                    class="block overflow-x-auto rounded-control border border-edge bg-bg p-3 font-mono text-xs break-all whitespace-pre-wrap text-text-muted"
                    >{{ deckKey.command }}</code
                >
            </div>

            <!-- Actions -->
            <div class="mt-auto flex flex-col gap-2 pt-2">
                <button
                    v-if="isNew"
                    type="button"
                    class="h-11 rounded-control bg-accent font-display text-sm font-semibold text-[#06121f] transition-opacity duration-150 hover:opacity-90 disabled:opacity-40"
                    :disabled="saving"
                    @click="create"
                >
                    Add key
                </button>

                <template v-else>
                    <button
                        type="button"
                        class="flex h-11 items-center justify-center gap-2 rounded-control border border-edge bg-surface font-display text-sm font-semibold text-text transition-colors duration-150 hover:border-accent/60"
                        @click="test"
                    >
                        <CirclePlay
                            class="size-4"
                            :stroke-width="1.75"
                            aria-hidden="true"
                        />
                        Test on Mac
                    </button>

                    <p
                        v-if="testResult"
                        class="font-mono text-xs"
                        :class="testResult.ok ? 'text-success' : 'text-danger'"
                        aria-live="polite"
                    >
                        {{ testResult.ok ? '✓ ran' : '✗' }}
                        {{
                            testResult.output || `${testResult.duration_ms} ms`
                        }}
                    </p>
                    <p
                        v-else-if="
                            deckKey?.needs_system_events && !canSendSystemEvents
                        "
                        class="font-mono text-xs text-text-subtle"
                    >
                        This key needs System Events. Run it from the deck ({{
                            deckUrl
                        }}) — Herd can’t send keystrokes.
                    </p>

                    <button
                        type="button"
                        class="flex h-11 items-center justify-center gap-2 rounded-control border border-edge font-display text-sm font-semibold text-danger transition-colors duration-150 hover:border-danger/60"
                        @click="remove"
                    >
                        <Trash2
                            class="size-4"
                            :stroke-width="1.75"
                            aria-hidden="true"
                        />
                        Remove key
                    </button>
                </template>
            </div>
        </template>
    </aside>
</template>
