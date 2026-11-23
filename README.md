# Mac Deck

A Stream Deck for your MacBook, driven from a tablet.

The tablet shows a 5×3 grid of keys. Tapping one sends nothing but that key's
id to a Laravel app on the Mac, which looks up what the key means and runs it:
open an app, run a Shortcut, send a keystroke, run a script, drive the music.
App keys wear the real macOS icon of the app they open, and toggle keys follow
the Mac — mute from the keyboard and the key on the tablet moves too.

Built for a Xiaomi Mi Pad 5 over USB-C, but any tablet with Chrome will do.

---

## How it connects

|                                | **USB mode** (default)                            | **LAN mode**                 |
| ------------------------------ | ------------------------------------------------- | ---------------------------- |
| How                            | USB-C cable, traffic tunnelled with `adb reverse` | Same Wi-Fi                   |
| Tablet opens                   | `http://localhost:8000`                           | `http://<mac-ip>:8000`       |
| Latency                        | ~10 ms                                            | 5–30 ms, jittery             |
| Reachable by others            | No — bound to `127.0.0.1`                         | Yes, so a PIN is required    |
| PWA, service worker, wake lock | Work out of the box                               | Need a Chrome flag or mkcert |
| Tablet battery                 | Charged by the MacBook                            | Separate charger             |

USB mode is the default because `http://localhost` counts as a secure context
in Chrome, so everything a PWA needs works with no certificate wrangling.

Switch with `DECK_MODE=usb` or `DECK_MODE=lan` in `.env`. An unrecognised
value falls back to `usb`, which is the mode that is not on the network.

---

## Getting started

```bash
cd ~/Herd/macdeck
composer install
cp .env.example .env            # if you do not have one
php artisan key:generate
php artisan migrate --seed
php artisan storage:link        # app icons are served from here
npm install && npm run build
chmod +x deck-usb.sh
php artisan deck:sync-icons     # pull the real icon for every app key
php artisan deck:doctor         # check the Mac is ready
```

Set in `.env`:

```dotenv
APP_URL=http://localhost:8000
DECK_MODE=usb
```

### One-time tablet setup (USB mode)

1. **On the Mi Pad 5**: Settings → About device → tap _MIUI version_ seven
   times → Settings → Additional settings → Developer options → turn on
   **USB debugging**.
2. **On the Mac**: `brew install android-platform-tools`
3. Plug in a **data-capable** USB-C cable. A charge-only cable will not work.
4. Run `adb devices`. Accept _"Allow USB debugging? / Always allow from this
   computer"_ on the tablet. The state must read `device`, not `unauthorized`.
5. Start the bridge and the server:
    ```bash
    ./deck-usb.sh          # in one Terminal tab, keeps adb reverse alive
    php artisan deck:serve # in another
    ```
6. On the tablet, open `http://localhost:8000` in Chrome, then ⋮ →
   **Add to Home screen**. It launches full screen in landscape.

---

## Running it day to day

```bash
php artisan deck:serve                # the deck
php artisan deck:serve --with-reverb  # and live state from the Mac
```

`deck:serve` binds the host the current mode needs, warns about anything
missing, and in LAN mode prints a pairing PIN.

**Run it from Terminal, not Herd.** macOS grants Accessibility and Automation
to the app that launched the PHP process. Started from Terminal, the deck
inherits Terminal's grant and can send keystrokes. Herd's php-fpm has no app
to grant anything to, so those keys fail silently — the deck answers `409`
and tells you to run it from `localhost:8000` instead.

`http://macdeck.test` (Herd's auto-site for `~/Herd`) shares the same database
and is handy for editing the layout from the Mac's own browser. Plain
`open -a`, URL and Shortcut keys work there; keystrokes, AppleScript and media
keys do not.

### Live state

`--with-reverb` starts the websocket server and a poller that reads the Mac
every two seconds, so muting from the keyboard moves the Mute key on the
tablet in under a second. Without the flag the deck works exactly as well,
it just will not notice changes made outside it.

Focus and Do Not Disturb are **not** polled: macOS keeps them behind Full Disk
Access. Those keys show whatever their last press set.

### Surviving a reboot

```bash
php artisan deck:install-agent    # starts deck-usb.sh at every login
php artisan deck:install-agent --uninstall
```

This installs a launchd agent at `~/Library/LaunchAgents/com.macdeck.usb.plist`
and logs to `/tmp/macdeck-usb.log`. After a reboot the USB tunnel comes back on
its own; Laravel still needs `php artisan deck:serve` in Terminal, for the
permission reason above.

---

## macOS permissions

Keystroke keys, some AppleScript and the media keys drive other apps through
System Events, which needs:

- **Accessibility** for the app running the deck — System Settings → Privacy &
  Security → Accessibility → add Terminal (or iTerm), then restart it.
- **Automation** — macOS prompts the first time each target app is driven.
  Click Allow.

`php artisan deck:doctor` checks both, along with `osascript`, the `shortcuts`
CLI, the storage link, the scripts directory, and the USB bridge or LAN
address. A key that hangs or does nothing is almost always one of these.

---

## LAN mode

```dotenv
DECK_MODE=lan
```

`deck:serve` then binds `0.0.0.0` and prints a four-digit PIN. The tablet is
sent to `/pair` until it enters it; five wrong tries throw the PIN away and
you need a new one from `php artisan deck:pin`. A paired tablet is remembered
across restarts.

```bash
php artisan deck:pin          # issue a new PIN
php artisan deck:unpair       # list paired devices
php artisan deck:unpair 1     # revoke one
php artisan deck:unpair --all
```

Only the SHA-256 of a device token is stored, in an httpOnly, SameSite=Strict
cookie.

### Installing the PWA over Wi-Fi

Chrome will not register a service worker on a plain-http LAN address. Either:

1. Add `http://<mac-ip>:8000` under
   `chrome://flags/#unsafely-treat-insecure-origin-as-secure` on the tablet, or
2. Serve HTTPS with [mkcert](https://github.com/FiloSottile/mkcert) and install
   the root CA on the tablet.

A PWA installed from the LAN URL is a separate app from the USB one. Install
both if you want both.

---

## Editing the layout

Tap **Edit** on the deck, or open `/edit`. Drag a key by its handle to move
it, tap it to edit, and changes save as you type. Keys can point at:

| Action      | Target                    | Runs                         |
| ----------- | ------------------------- | ---------------------------- |
| App         | `Visual Studio Code`      | `open -a`                    |
| URL         | `https://…`               | `open` — http and https only |
| Shortcut    | a Shortcuts name          | `shortcuts run`              |
| Script      | a file in `deck-scripts/` | `bash`                       |
| Keys        | a key plus modifiers      | System Events keystroke      |
| AppleScript | a script you write        | `osascript`                  |
| Media       | play/pause, next, volume… | fixed AppleScript            |

Icons come from the installed app, a Lucide line icon, or your own upload
(png/webp/svg, up to 1 MB).

Every command is built on the Mac from the stored row and run as an argv
array. The tablet never sends a command, and nothing reaches a shell. Scripts
can only come from `deck-scripts/`, resolved with `realpath()` so neither
`../` nor a symlink gets out.

### The example scripts

`deck-scripts/` ships with `serve.sh`, `git-pull.sh`, `clear.sh` and
`tinker.sh`. They act on `~/Herd/macdeck` unless you set `DECK_PROJECT_DIR`.
Files starting with `_` are helpers and are not offered as keys.

---

## Troubleshooting

| Symptom                                 | Cause                                                                                                                         |
| --------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| `adb devices` is empty                  | Charge-only cable. Use one that carries data.                                                                                 |
| Device reads `unauthorized`             | Accept the prompt on the tablet. If it never appears: Developer options → _Revoke USB debugging authorizations_, then replug. |
| Worked yesterday, not today             | A MIUI update can turn USB debugging back off.                                                                                |
| Tablet loads nothing                    | `adb reverse --list` should show `tcp:8000`. Start `./deck-usb.sh`.                                                           |
| A key hangs for five seconds            | System Events has no Accessibility grant. Run `deck:doctor`.                                                                  |
| A key says "Couldn't find shortcut"     | The Shortcut named on that key does not exist. Rename it or repoint the key.                                                  |
| Keystroke keys fail from `macdeck.test` | Expected. Use `localhost:8000`.                                                                                               |
| Tablet sits at 100% charge              | Turn on MIUI's battery protection / optimised charging.                                                                       |

---

## Development

```bash
npm run dev            # Vite with hot reload
composer ci:check      # format, lint, types, PHPStan, tests
php artisan test
```

With `npm run dev` the tablet needs Vite too:

- USB: `DECK_PORTS="8000 8080 5173" ./deck-usb.sh`
- LAN: set `server.host` to `0.0.0.0` and `hmr.host` to the Mac's address.

Every macOS call is faked in tests, so the suite runs anywhere.

---

## Commands

| Command                            | Does                                      |
| ---------------------------------- | ----------------------------------------- |
| `deck:serve [--with-reverb]`       | Serve the deck on the host the mode needs |
| `deck:doctor`                      | Check everything the deck depends on      |
| `deck:sync-icons [--force]`        | Pull the real icon for every app key      |
| `deck:pin`                         | Issue a pairing PIN (LAN mode)            |
| `deck:unpair [id] [--all]`         | List or revoke paired tablets             |
| `deck:install-agent [--uninstall]` | Keep the USB tunnel alive from login      |
| `deck:poll-state`                  | Read the Mac's volume and mic state once  |
