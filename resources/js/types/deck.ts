export type DeckKey = {
    id: number;
    position: number;
    label: string;
    action_type: string;
    action_label: string;
    icon: string | null;
    icon_url: string | null;
    is_toggle: boolean;
    toggle_key: string | null;
    is_on: boolean;
    /** Both faces of a toggle, so the key can swap without a round trip. */
    off_label: string;
    off_icon: string | null;
    on_label: string;
    on_icon: string | null;
};

export type DeckPage = {
    id: number;
    name: string;
};

export type DeckGrid = {
    cols: number;
    rows: number;
};

export type DeckVolume = {
    level: number | null;
    muted: boolean | null;
};

export type DeckConnection = {
    mode: 'usb' | 'lan';
    host: string;
};

/** What POST /buttons/{id}/run answers with. */
export type RunResult = {
    ok: boolean;
    output: string;
    duration_ms: number;
    /** New toggle state, for toggle keys. */
    state?: boolean;
    /** Fresh reading after a media key, which may have moved the volume. */
    volume?: DeckVolume;
};

/** The footer's one-line account of the last press. */
export type LastAction = {
    ok: boolean;
    label: string;
    message: string;
    durationMs: number;
};

/**
 * A key's action target. Typed concretely rather than as `unknown` so it
 * satisfies Inertia's FormDataConvertible when the panel posts it.
 */
export type ActionPayload = Record<string, string | string[] | null>;

/** A key in edit mode: everything the deck hides, plus the command preview. */
export type EditKey = {
    id: number;
    page_id: number;
    position: number;
    label: string;
    action_type: string;
    action_label: string;
    payload: ActionPayload;
    icon: string | null;
    icon_source: 'auto' | 'line' | 'upload';
    icon_url: string | null;
    toggle_key: string | null;
    on_label: string | null;
    on_icon: string | null;
    command: string;
    needs_system_events: boolean;
};

export type ActionTypeOption = {
    value: string;
    label: string;
    needs_system_events: boolean;
};
