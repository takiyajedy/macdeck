# Mac Deck — Development Plan

> Stream Deck-style web app. A **Xiaomi Mi Pad 5** (Android, Chrome PWA) is the deck; a **Laravel app running on the MacBook** receives button presses and executes macOS actions.
>
> This document is the brief for Claude Code. Build in the phases below, in order. Each phase ends with acceptance criteria — do not move on until they pass.

---

## 1. Goals & non-goals

**Goals**

- Tap a key on the tablet → action runs on the Mac in < 300 ms on LAN.
- Multiple pages of 5×3 keys (15 per page).
- Edit layout from the tablet itself (label, icon, action type, target, reorder).
- Real macOS app icons on app keys (extracted from the installed `.app`).
- Toggle keys with live state (mic mute, DND, focus, output mute).
- Two connection modes:
    - **USB mode (default, at the desk)**: Mi Pad 5 plugged into the MacBook with USB-C, traffic tunnelled with `adb reverse`, tablet opens `http://localhost:8000`.
    - **LAN mode (backup)**: same Wi-Fi, tablet opens `http://<mac-lan-ip>:8000`.
- PIN pairing in LAN mode so nobody else on the Wi-Fi can trigger actions.
- Installable PWA, full-screen, landscape on Mi Pad 5.

**Non-goals (for v1)**

- Remote control over the internet (LAN only).
- Multi-user / multi-Mac.
- Physical hardware Stream Deck support.

---

## 2. Tech stack

| Layer              | Choice                                                                                    |
| ------------------ | ----------------------------------------------------------------------------------------- |
| Backend            | Laravel (latest stable, 12+), PHP 8.3+                                                    |
| DB                 | SQLite (`database/database.sqlite`) — single-user local app                               |
| Frontend           | Inertia.js + Vue 3 (`<script setup>`) + Tailwind CSS                                      |
| Realtime (Phase 6) | Laravel Reverb                                                                            |
| Runs on            | MacBook (macOS), project at `~/Herd/macdeck`, deck server started from Terminal (see §16) |
| Client             | Mi Pad 5 — Chrome, installed as PWA                                                       |

Start with the official Laravel Vue starter kit (Inertia + Vue + Tailwind), then strip the default auth UI — we use PIN pairing instead (see §7).

---

## 3. Architecture

```
                    USB mode: USB-C cable + adb reverse
                    (tablet → localhost:8000 → Mac 127.0.0.1:8000)
┌──────────────────────┐ ───────────────▶ ┌─────────────────────────────┐
│ Mi Pad 5 (PWA)       │  POST /run/{id}   │ MacBook                     │
│ Vue deck grid        │ ◀─────────────── │ Laravel (php artisan serve) │
│                      │   JSON result     │  └─ ActionRunner            │
│                      │ ◀── Reverb ───── │       └─ Process::run(...)  │
└──────────────────────┘  (state push)     │          open / osascript / │
                    LAN mode: same Wi-Fi   │          shortcuts / bash   │
                    (tablet → <mac-ip>:8000)└─────────────────────────────┘
```

- Mode is set by `DECK_MODE=usb|lan` in `.env` (see §15).
    - `usb` → server binds `127.0.0.1:8000`. Not reachable from the network at all.
    - `lan` → server binds `0.0.0.0:8000` so the tablet can reach `http://<mac-lan-ip>:8000`.
- `php artisan deck:serve` starts the server with the right host for the current mode (see §15).
- The request carries **only a `button_id`**. The command is built server-side from the DB row. Never accept raw commands from the client.
- Every command is executed with `Process::run([...])` using an **argv array**, never a shell string.

---

## 4. Database schema

### `pages`

| column     | type         | notes                             |
| ---------- | ------------ | --------------------------------- |
| id         | bigint PK    |                                   |
| name       | string       | "Dev", "Media", "Meeting", "Apps" |
| sort_order | unsigned int | tab order                         |
| timestamps |              |                                   |

### `buttons`

| column      | type                       | notes                                                                             |
| ----------- | -------------------------- | --------------------------------------------------------------------------------- |
| id          | bigint PK                  |                                                                                   |
| page_id     | FK → pages, cascade delete |                                                                                   |
| position    | unsigned tinyint           | 0–14 (row-major in 5×3 grid). Unique per page.                                    |
| label       | string                     |                                                                                   |
| action_type | string                     | `app` \| `url` \| `shortcut` \| `script` \| `keystroke` \| `osascript` \| `media` |
| payload     | json                       | shape depends on type (see §5)                                                    |
| icon        | string, nullable           | line-icon key, e.g. `code`, `terminal`, `moon`                                    |
| icon_source | string, default `auto`     | `auto` (from app) \| `line` \| `upload`                                           |
| icon_path   | string, nullable           | public-disk path, e.g. `icons/google-chrome.png`                                  |
| toggle_key  | string, nullable           | if set, button is a toggle bound to `deck_states.key`                             |
| on_label    | string, nullable           | label when toggle is on                                                           |
| on_icon     | string, nullable           | line icon when toggle is on                                                       |
| timestamps  |                            |                                                                                   |

Unique index: `(page_id, position)`.

### `deck_states`

| column     | type      | notes                                       |
| ---------- | --------- | ------------------------------------------- |
| key        | string PK | `mic_muted`, `dnd`, `focus`, `output_muted` |
| value      | boolean   |                                             |
| updated_at | timestamp |                                             |

### `paired_devices`

| column       | type                | notes                                           |
| ------------ | ------------------- | ----------------------------------------------- |
| id           | bigint PK           |                                                 |
| name         | string              | e.g. "Mi Pad 5" (from user agent or user input) |
| token_hash   | string              | sha256 of device token                          |
| last_seen_at | timestamp, nullable |                                                 |
| timestamps   |                     |                                                 |

### `action_logs` (optional, keep last 200)

| column      | type           | notes                 |
| ----------- | -------------- | --------------------- |
| id          | bigint PK      |                       |
| button_id   | FK nullable    |                       |
| ok          | boolean        |                       |
| duration_ms | unsigned int   |                       |
| output      | text, nullable | trimmed to 2000 chars |
| created_at  | timestamp      |                       |

---

## 5. Action types → command mapping

Implement in `app/Services/ActionRunner.php`. Use a `match` on `action_type`. All commands are argv arrays.

| action_type | payload shape                                                                                | command                                                                                                                                                                              |
| ----------- | -------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `app`       | `{"app": "Visual Studio Code"}`                                                              | `['open', '-a', $app]`                                                                                                                                                               |
| `url`       | `{"url": "http://localhost:8000"}`                                                           | `['open', $url]` — validate scheme is `http`/`https`                                                                                                                                 |
| `shortcut`  | `{"name": "Toggle Focus"}`                                                                   | `['shortcuts', 'run', $name]`                                                                                                                                                        |
| `script`    | `{"path": "serve.sh"}`                                                                       | `['bash', $scriptsDir.'/'.$basename]` — **only** files inside `config('deck.scripts_path')`, resolve with `realpath()` and reject anything outside                                   |
| `keystroke` | `{"key": "4", "modifiers": ["command","shift"]}`                                             | `['osascript', '-e', 'tell application "System Events" to keystroke "4" using {command down, shift down}']` — build from whitelisted modifiers; escape the key                       |
| `osascript` | `{"script": "..."}`                                                                          | `['osascript', '-e', $script]` — editable only from the paired tablet's edit mode                                                                                                    |
| `media`     | `{"command": "playpause" \| "next" \| "previous" \| "volume_up" \| "volume_down" \| "mute"}` | map to fixed AppleScript strings (e.g. `set volume output volume ((output volume of (get volume settings)) + 6)`; play/pause via `tell application "Spotify" to playpause` or Music) |

Rules:

- `Process::timeout(15)`.
- Return `['ok' => bool, 'output' => string, 'duration_ms' => int]`.
- Toggle buttons: flip `deck_states[toggle_key]` **after** a successful run, return the new state.
- Log every run to `action_logs`.

`config/deck.php`:

```php
return [
    // usb = adb reverse over USB-C (bind 127.0.0.1, no PIN)
    // lan = same Wi-Fi (bind 0.0.0.0, PIN pairing required)
    'mode' => env('DECK_MODE', 'usb'),

    'port' => (int) env('DECK_PORT', 8000),
    'reverb_port' => (int) env('REVERB_PORT', 8080),

    // Host headers accepted in USB mode (DNS-rebinding guard).
    // macdeck.test = Herd's auto site, for editing from the Mac's own browser (see §16)
    'usb_allowed_hosts' => ['localhost', '127.0.0.1', 'macdeck.test'],

    'scripts_path' => env('DECK_SCRIPTS_PATH', base_path('deck-scripts')),
    'pin_ttl_minutes' => 10,
    'grid' => ['cols' => 5, 'rows' => 3],
];
```

Ship example scripts in `deck-scripts/`: `serve.sh`, `git-pull.sh`, `clear.sh` (`php artisan optimize:clear` in a configurable project dir), `tinker.sh`.

---

## 6. Real app icons

`app/Services/AppIconService.php` + `resources/scripts/app-icon.js` (JXA).

- Resolve `.app` path: check `/Applications`, `/System/Applications`, `/System/Applications/Utilities`, `/Applications/Utilities`, `~/Applications`; fall back to `mdfind 'kMDItemContentType == "com.apple.application-bundle" && kMDItemFSName == "<Name>.app"'`.
- Extract with `osascript -l JavaScript resources/scripts/app-icon.js <appPath> <outPng>` using `NSWorkspace.sharedWorkspace.iconForFile()` → PNG (works for apps with only `Assets.car`, e.g. Safari/Notes).
- Resize: `sips -Z 256 <outPng>`.
- Save to `storage/app/public/icons/<slug>.png`; requires `php artisan storage:link`.
- `ButtonObserver::saving`: if `action_type = app` and `icon_source = auto` and (payload changed or no icon) → extract.
- Artisan command `deck:sync-icons {--force}`.
- `icon_source = upload`: accept png/webp/svg ≤ 1 MB, store to `icons/uploads/`.
- Frontend: if `icon_path` → `<img>` (no tinted tile behind it — real icons have their own shape). Else → line icon in tinted tile.

JXA script:

```javascript
ObjC.import('AppKit');
function run(argv) {
    const image = $.NSWorkspace.sharedWorkspace.iconForFile(argv[0]);
    const rep = $.NSBitmapImageRep.imageRepWithData(image.TIFFRepresentation);
    const png = rep.representationUsingTypeProperties(
        4,
        $.NSDictionary.dictionary,
    ); // 4 = PNG
    if (!png.writeToFileAtomically(argv[1], true))
        throw new Error('write failed');
    return argv[1];
}
```

---

## 7. Security — PIN pairing

### USB mode

- Server is bound to `127.0.0.1`, so only the Mac itself (and the tablet through `adb reverse`) can connect. **PIN pairing is skipped.**
- Still enforce, via middleware `EnsureAllowedHost`:
    - `request()->ip()` must be `127.0.0.1` or `::1`, otherwise 403.
    - `Host` header (without port) must be in `config('deck.usb_allowed_hosts')`, otherwise 403. This blocks DNS-rebinding attacks from a malicious web page opened in the Mac's own browser.
- CSRF protection stays on.

### LAN mode

LAN is not trusted (anyone on the same Wi-Fi can hit port 8000).

1. On first visit from an unpaired device → `/pair` screen.
2. Mac generates a 4-digit PIN: `php artisan deck:pin` prints it in Terminal (also shown in the server's startup output). Store hashed in cache with TTL `pin_ttl_minutes`. Max 5 wrong attempts → PIN invalidated, rate limit `/pair` (`throttle:5,1`).
3. Correct PIN → create `paired_devices` row, issue a random 64-char token, set it as an **httpOnly, SameSite=Strict cookie** (long-lived, 1 year) if "Remember this tablet" is checked, else session-only.
4. Middleware `EnsurePairedDevice` on every route except `/pair`, PWA assets, and `/up`. It is a no-op when `deck.mode = usb`; in USB mode `/pair` redirects to `/`. Compares `sha256(cookie)` to `paired_devices.token_hash`; updates `last_seen_at`.
5. `php artisan deck:unpair {id?}` / `--all` to revoke.
6. CSRF stays on for all POST routes (Inertia handles the token).

---

## 8. Routes

```
GET    /pair                      PairController@show
POST   /pair                      PairController@store         (throttle:5,1)

GET    /                          DeckController@index         ?page={id}
POST   /buttons/{button}/run      RunButtonController          → JSON result
GET    /edit                      EditController@index         ?page={id}
POST   /pages                     PageController@store
PATCH  /pages/{page}              PageController@update
DELETE /pages/{page}              PageController@destroy
POST   /buttons                   ButtonController@store
PATCH  /buttons/{button}          ButtonController@update
DELETE /buttons/{button}          ButtonController@destroy
POST   /pages/{page}/reorder      ButtonController@reorder     body: [{id, position}]
POST   /buttons/{button}/icon     ButtonIconController@store   (upload)
POST   /buttons/{button}/test     RunButtonController (same as run, from edit panel)
```

Use Form Requests for validation; validate `payload` shape per `action_type`.

---

## 9. UI spec (from the approved design)

Target viewport: **1280 × 800 CSS px, landscape** (Mi Pad 5 at DPR 2). Dark theme only.

**Tokens**

| token                      | value                                                                                     |
| -------------------------- | ----------------------------------------------------------------------------------------- |
| bg                         | `#0B0C0E`                                                                                 |
| surface / key              | `#15171B`                                                                                 |
| surface-2 (panels, footer) | `#121418`                                                                                 |
| border                     | `#24272D`                                                                                 |
| text                       | `#EEF0F3`                                                                                 |
| text-muted                 | `#9AA0A8`                                                                                 |
| text-subtle (mono labels)  | `#8A919B`                                                                                 |
| accent                     | `#4C9AFF` (tint tiles at 13% alpha)                                                       |
| toggle-on                  | border `#FF8A3D`, tile `rgba(255,138,61,.16)`, icon `#FFB07A`                             |
| success                    | `#3DDC97`                                                                                 |
| danger text                | `#FF8F8F`                                                                                 |
| radius key                 | 20px; tile 16px; buttons 12px                                                             |
| fonts                      | Space Grotesk (labels/headings 600–700), Inter (UI), JetBrains Mono (status, action type) |

Touch targets ≥ 44px. Line icons: 24 viewBox, stroke 1.75, round caps (Lucide works — use `lucide-vue-next`).

### Screen A — Deck (`/`)

- Padding 28px 40px, vertical stack, gap 24px.
- **Header (56px)**: left = logo tile + "Mac Deck" + mono status line (`● Connected · MacBook Pro · 14 ms`, green dot). Center = segmented page tabs (44px tall, active bg `#262A31`). Right = clock (mono 18px), Edit button, Settings button (44×44).
- **Grid**: CSS grid 5 cols × 3 rows, gap 16px, fills remaining height.
- **Key**: padding 20px, column, space-between. Top: 56px icon tile (or real app icon). Bottom: label (Space Grotesk 19px/600) + action type (mono 12px muted). Toggle on → orange border + "ON" pill top-right. Press → scale(0.96), accent border, 200 ms.
- Empty slot: dashed border, "+ Add button" → opens edit mode with that slot selected.
- **Footer (60px)**: left = volume icon + bar + % (mono). Center = last action result (`✓ Opened VS Code  182 ms`, `aria-live="polite"`), or "Ready — tap a key". Right = mic status pill + `Dev · 14/15`.
- Optimistic press feedback immediately; show error state (red border flash + message in footer) if `ok: false`.

### Screen B — Edit mode (`/edit`)

- Left: same grid (gap 14px), each key shows a 6-dot drag handle; selected key = 2px accent border + 4px accent glow. Header "Editing layout · Page: Dev · 5×3", buttons "New page" and "Done" (accent).
- Hint bar: "Drag a key to reorder · tap to edit · changes save to your Mac instantly".
- Right panel 384px (`#111316`, left border): selected key preview, **Label** input, **Icon source** segmented (Auto from app / Line icon / Upload), **Icon** picker grid (8 per row, 36px) when source = line, **Action** segmented (App, URL, Shortcut, Script, Keys, AppleScript), **Target** input (label/placeholder changes per type), **command preview** box (`$ open -a "Visual Studio Code"`), then "Test on Mac", "Save", "Remove button".
- Drag & drop reorder: `vuedraggable` (SortableJS) with touch support; persist via `/pages/{page}/reorder`.
- Autosave on blur/change (debounced 400 ms) — "Save" remains as explicit fallback.

### Screen C — Pair (`/pair`)

- Two columns. Left: logo, H1 "Connect this tablet to your MacBook", explainer, 3 numbered steps (start server with `php artisan serve --host=0.0.0.0`; enter PIN; Chrome ⋮ → Add to Home screen).
- Right card 440px: Mac host row, "Enter PIN" + 4 dots, 3×4 keypad (64px keys: 1–9, Clear, 0, ⌫), "Remember this tablet" checkbox. On success → green dots → "Open deck" button.

---

## 10. PWA

- `public/manifest.webmanifest`: `name: "Mac Deck"`, `display: "fullscreen"` (fallback `standalone`), `orientation: "landscape"`, `background_color` & `theme_color: "#0B0C0E"`, icons 192/512 (simple grid-mark logo, maskable).
- Minimal service worker: cache app shell + fonts only. **Never cache** `/buttons/*/run` or any POST.
- Prevent accidental gestures: `overscroll-behavior: none`, `user-select: none` on keys, `touch-action: manipulation`, disable long-press context menu on keys.
- Keep screen awake while deck is open: Screen Wake Lock API (`navigator.wakeLock.request('screen')`), re-request on `visibilitychange`.
- Chrome requires a secure context for service workers & Wake Lock.
    - **USB mode**: `http://localhost:8000` counts as a secure context, so everything works with no extra setup. This is the main reason USB mode is the default.
    - **LAN mode** options (document both in README):
        1. Chrome flag `chrome://flags/#unsafely-treat-insecure-origin-as-secure` → add `http://<mac-ip>:8000` (simplest for personal use).
        2. Local HTTPS with `mkcert` + install the root CA on the tablet.
- Install the PWA from `http://localhost:8000` (USB mode). A PWA installed from the LAN URL is a separate app; if both are wanted, install both and name them "Mac Deck" and "Mac Deck (Wi-Fi)".

---

## 11. macOS permissions (document in README)

- `keystroke` and controlling other apps via System Events needs **Accessibility** + **Automation** permission for the process that runs PHP.
- Run the server from **Terminal / iTerm** (`php artisan serve --host=0.0.0.0 --port=8000`) and grant that terminal app Accessibility in System Settings → Privacy & Security. Running under Herd's php-fpm can fail silently.
- First run of each Automation target triggers a macOS prompt on the Mac — click Allow.
- Provide `php artisan deck:doctor` that checks: `osascript` works, System Events accessible (try a harmless `tell application "System Events" to get name of first process`), `shortcuts` CLI exists, storage link exists, scripts dir readable, current `DECK_MODE`, and:
    - LAN mode: LAN IP detected.
    - USB mode: `adb` found in PATH, `adb devices` shows a device in `device` state (warn on `unauthorized` → "accept the USB debugging prompt on the tablet"), `adb reverse --list` contains `tcp:8000`.

---

## 12. Phases & acceptance criteria

### Phase 1 — Skeleton & data

- New Laravel app, Inertia + Vue + Tailwind, SQLite.
- Migrations + models (`Page`, `Button`, `DeckState`, `PairedDevice`, `ActionLog`) with casts and relations.
- Seeder with 4 pages matching the design (Dev, Media, Meeting, Apps), 15 slots each (some empty).
- `config/deck.php`, `deck-scripts/` examples.

✅ `php artisan migrate --seed` works; `Page::with('buttons')->get()` returns 4 pages.

### Phase 2 — ActionRunner + run endpoint

- `ActionRunner` with all types from §5, strict validation, argv arrays only, script path jail.
- `POST /buttons/{button}/run` returns JSON; toggles flip `deck_states`.
- Feature tests using `Process::fake()` for every action type, including rejection of script path traversal (`../../etc/passwd`) and non-http URL schemes.

✅ Tests green. Manually: `curl -X POST` (with session) opens VS Code on the Mac.

### Phase 3 — Deck UI

- Deck page per §9 Screen A, page tabs, press feedback, footer last-action, clock.
- Responsive guard: designed for 1280×800 but must not break at 1194×834 or 1024×768.

✅ On the Mi Pad 5, tapping keys runs actions; toggles show ON state from server.

### Phase 4 — Connection modes, pairing & security

- `DECK_MODE` config, `deck:serve` command, `EnsureAllowedHost` middleware (USB mode).
- `deck-usb.sh` auto-reconnect script (§15).
- `/pair`, `deck:pin`, `deck:unpair`, `EnsurePairedDevice` middleware, throttling (LAN mode).
- Feature tests: USB mode rejects a non-loopback IP and a foreign `Host` header; LAN mode redirects unpaired requests to `/pair`.

✅ USB mode: with the cable plugged in and `deck-usb.sh` running, the tablet opens `http://localhost:8000` with no PIN; unplug + replug restores it within ~5 s with no manual command.
✅ LAN mode: unpaired device is always redirected to `/pair`; wrong PIN ×5 locks; paired tablet survives server restart.

### Phase 5 — Edit mode + icons

- Edit screen per §9 Screen B with drag-reorder, CRUD, test run, autosave.
- `AppIconService`, observer, `deck:sync-icons`, upload support.

✅ Changing an app key's target to "Google Chrome" shows the real Chrome icon within a second; reorder persists after refresh.

### Phase 6 — Realtime state (optional for v1)

- Reverb: broadcast `DeckStateChanged` and `ButtonsUpdated` so multiple open clients stay in sync.
- Poll real macOS state every few seconds via a scheduled command (e.g. output volume/mute via `osascript -e 'get volume settings'`) and broadcast changes.

✅ Muting from the Mac keyboard updates the Mute key on the tablet within ~3 s.

### Phase 7 — PWA & polish

- Manifest, service worker, wake lock, gesture guards, `deck:doctor`, README.
- launchd agent for `deck-usb.sh` (§15) with install/uninstall instructions in README.
- Connection status in the deck header reflects the mode: `● USB · MacBook Pro · 2 ms` or `● Wi-Fi · MacBook Pro · 14 ms`. If requests start failing, show "Disconnected — check cable" (USB) or "Disconnected — check Wi-Fi" (LAN) and retry every 2 s.

✅ "Add to Home screen" on Mi Pad 5 launches full-screen landscape with no browser chrome; screen stays on.
✅ After a Mac reboot and login, the deck works over USB without opening Terminal for adb (launchd handles it). Laravel itself still needs `deck:serve`.

---

## 13. Suggested file structure

```
deck-usb.sh
stubs/com.macdeck.usb.plist
app/
  Console/Commands/{DeckServe,DeckPin,DeckUnpair,SyncDeckIcons,DeckDoctor,DeckInstallAgent}.php
  Http/Controllers/{Deck,Edit,Page,Button,ButtonIcon,RunButton,Pair}Controller.php
  Http/Middleware/{EnsureAllowedHost,EnsurePairedDevice}.php
  Http/Requests/{StoreButtonRequest,UpdateButtonRequest,ReorderButtonsRequest}.php
  Models/{Page,Button,DeckState,PairedDevice,ActionLog}.php
  Observers/ButtonObserver.php
  Services/{ActionRunner,AppIconService,CommandPreview}.php
config/deck.php
deck-scripts/{serve,git-pull,clear,tinker}.sh
resources/
  scripts/app-icon.js
  js/Pages/{Deck,Edit,Pair}.vue
  js/Components/{DeckKey,PageTabs,DeckFooter,EditPanel,PinPad,KeyIcon}.vue
public/{manifest.webmanifest,sw.js,icons/}
```

`CommandPreview` service returns the human-readable command string shown in the edit panel (same mapping as `ActionRunner`, no execution) — share the mapping logic so they never drift.

---

## 14. Coding conventions

- PHP: strict types, typed properties, Form Requests, no logic in controllers beyond orchestration.
- Never build shell strings. Never pass user input into `osascript -e` except the `osascript` action type (owner-authored) and escaped keystroke keys.
- Vue: `<script setup>`, composables for `useDeckRun()`, `useClock()`, `useWakeLock()`.
- Tests: Pest, `Process::fake()` for all macOS calls so CI runs on Linux.
- Commit per phase with a clear message.

---

## 15. USB mode (USB-C + adb reverse)

### Why it's the default

|                                    | LAN (Wi-Fi)                 | USB-C + adb reverse                                    |
| ---------------------------------- | --------------------------- | ------------------------------------------------------ |
| Latency                            | 5–30 ms, jittery            | ~1–3 ms, stable                                        |
| Depends on Wi-Fi                   | Yes                         | No                                                     |
| Reachable by others on the network | Yes (needs PIN)             | No (bound to 127.0.0.1)                                |
| PWA / service worker / wake lock   | Needs Chrome flag or mkcert | Works out of the box (`localhost` is a secure context) |
| Tablet battery                     | Separate charger            | Charged by the MacBook                                 |

### One-time setup (document in README)

1. **Mi Pad 5**: Settings → About device → tap _MIUI version_ 7× → Settings → Additional settings → Developer options → enable **USB debugging**.
2. **Mac**: `brew install android-platform-tools`
3. Plug in a **data-capable** USB-C cable → `adb devices` → accept _"Allow USB debugging? / Always allow from this computer"_ on the tablet → status must be `device`.
4. `.env`: `DECK_MODE=usb`
5. Run `./deck-usb.sh` (or install the launchd agent below) and `php artisan deck:serve`.
6. Tablet Chrome → `http://localhost:8000` → ⋮ → **Add to Home screen**.

### `deck:serve` command

- Reads `deck.mode` and `deck.port`.
- `usb` → runs `php artisan serve --host=127.0.0.1 --port={port}` and prints `USB mode — open http://localhost:{port} on the tablet`. If `adb` is installed and no reverse for the port exists, prints a warning to start `deck-usb.sh`.
- `lan` → detects the LAN IP (`ipconfig getifaddr en0`, fall back to `en1`), generates a PIN (same as `deck:pin`), runs `php artisan serve --host=0.0.0.0 --port={port}`, prints `LAN mode — open http://<ip>:{port} on the tablet · PIN: 1234`.
- Optional flag `--with-reverb` starts `php artisan reverb:start` alongside (bind host follows the same mode rule).

### `deck-usb.sh` — auto-reconnect

`adb reverse` is lost whenever the cable is unplugged, the tablet reboots or the Mac sleeps. This script waits for the tablet and re-applies the reverse each time it reconnects.

```bash
#!/usr/bin/env bash
# Keeps adb reverse alive for Mac Deck over USB-C
set -u

ADB="${ADB:-$(command -v adb || echo /opt/homebrew/bin/adb)}"
PORTS=(${DECK_PORTS:-8000 8080})

echo "[deck-usb] using $ADB, ports: ${PORTS[*]}"
echo "[deck-usb] waiting for tablet..."

while true; do
  "$ADB" wait-for-device 2>/dev/null

  for p in "${PORTS[@]}"; do
    "$ADB" reverse "tcp:$p" "tcp:$p" >/dev/null 2>&1
  done
  echo "[deck-usb] $(date '+%H:%M:%S') reverse active on ${PORTS[*]}"

  # Stay here while the device is connected; loop back when it disappears
  while "$ADB" get-state >/dev/null 2>&1; do
    sleep 3
  done
  echo "[deck-usb] $(date '+%H:%M:%S') tablet disconnected"
done
```

### launchd agent — start `deck-usb.sh` automatically at login

`stubs/com.macdeck.usb.plist`. launchd does **not** expand `~` or `$HOME`, so the path must be absolute. Provide `php artisan deck:install-agent` that reads the stub, replaces `__PROJECT_PATH__` with `base_path()` (resolves to `/Users/<username>/Herd/macdeck`), writes it to `~/Library/LaunchAgents/com.macdeck.usb.plist`, and runs `launchctl load` on it. `--uninstall` unloads and deletes it.

```xml
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
  <key>Label</key>
  <string>com.macdeck.usb</string>
  <key>ProgramArguments</key>
  <array>
    <string>/bin/bash</string>
    <string>__PROJECT_PATH__/deck-usb.sh</string>
  </array>
  <key>EnvironmentVariables</key>
  <dict>
    <!-- launchd has a minimal PATH; include Homebrew so adb is found -->
    <key>PATH</key>
    <string>/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin</string>
  </dict>
  <key>RunAtLoad</key>
  <true/>
  <key>KeepAlive</key>
  <true/>
  <key>StandardOutPath</key>
  <string>/tmp/macdeck-usb.log</string>
  <key>StandardErrorPath</key>
  <string>/tmp/macdeck-usb.log</string>
</dict>
</plist>
```

### Gotchas (README "Troubleshooting")

- `adb devices` empty → the cable is charge-only; use a data cable.
- `unauthorized` → accept the prompt on the tablet; if it never appears, Developer options → _Revoke USB debugging authorizations_, then replug.
- MIUI system updates sometimes turn USB debugging off — re-enable it.
- The tablet sits at 100% charge permanently; enable any battery-protection / optimized-charging option MIUI offers.
- Keep the PIN code path even in USB mode so switching to `DECK_MODE=lan` works without code changes.

---

## 16. Project location & Laravel Herd

The project lives at **`~/Herd/macdeck`** (absolute: `/Users/<username>/Herd/macdeck`). `~/Herd` is Herd's parked folder, so Herd automatically serves it as **`http://macdeck.test`** through its own nginx + php-fpm.

### Two ways the same codebase is served

| URL                     | Served by                                                   | Used for                                                 |
| ----------------------- | ----------------------------------------------------------- | -------------------------------------------------------- |
| `http://localhost:8000` | `php artisan deck:serve`, started from **Terminal / iTerm** | **The tablet deck.** All actions run from here.          |
| `http://macdeck.test`   | Herd (php-fpm)                                              | Optional: editing the layout from the Mac's own browser. |

Both share the same SQLite file and `storage/`, so edits made on either show up on both.

### Why the deck must not run through Herd

- macOS grants Accessibility / Automation permission to the **app that launched the PHP process**. With `deck:serve` started from Terminal, permission goes to Terminal, and the user can grant it in System Settings.
- Herd's php-fpm runs in the background with no app to grant permission to. Actions that use System Events (`keystroke`, some `osascript`, some `media`) fail silently there. Plain `open -a` / `open <url>` / `shortcuts run` usually still work.
- So: when a request comes in on host `macdeck.test` and the button's action type needs System Events (`keystroke`, `osascript`, `media`), `RunButtonController` returns `409` with the message _"Run this from the deck (localhost:8000). Herd can't send keystrokes."_ The edit panel shows this message for "Test on Mac" when used from `macdeck.test`.

### PHP binary

- `php` in Terminal is Herd's PHP CLI (`~/Library/Application Support/Herd/bin/php`). That's fine for `deck:serve`; no separate PHP install needed.
- `deck-usb.sh` / the launchd agent don't use PHP, only `adb`.

### Vite during development

- Day-to-day use: `npm run build` once. The tablet loads compiled assets from `localhost:8000`, nothing else needed.
- While developing with `npm run dev`: the tablet must also reach Vite's dev server.
    - USB mode: add `5173` to the reverse ports → `DECK_PORTS="8000 8080 5173" ./deck-usb.sh`.
    - Set in `vite.config.js`: `server: { host: '127.0.0.1', port: 5173, strictPort: true, hmr: { host: 'localhost' } }` so `public/hot` points to `http://localhost:5173`, which works on both the Mac and the tablet via adb reverse.
    - LAN mode dev: `server.host: '0.0.0.0'` and `hmr.host: '<mac-lan-ip>'`.

### Setup commands (README "Getting started")

```bash
cd ~/Herd
laravel new macdeck            # choose Vue starter kit, SQLite, Pest
cd macdeck
cp .env.example .env           # if not created
# set in .env:
#   APP_URL=http://localhost:8000
#   DECK_MODE=usb
php artisan migrate --seed
php artisan storage:link
npm install && npm run build
chmod +x deck-usb.sh
php artisan deck:install-agent # starts adb reverse at every login
php artisan deck:doctor        # verify everything
php artisan deck:serve         # keep this Terminal tab open
```
