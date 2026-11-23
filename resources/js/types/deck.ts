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
