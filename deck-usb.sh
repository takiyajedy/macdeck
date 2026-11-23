#!/usr/bin/env bash
# Keeps `adb reverse` alive for Mac Deck over USB-C.
#
# The tunnel is lost whenever the cable is unplugged, the tablet reboots, the
# Mac sleeps, or the adb server restarts. This watches the tunnel itself
# rather than the device: a quick disconnect and reconnect drops the reverse
# but the device is back before a device-state poll would notice, which left
# the deck unreachable with the watcher none the wiser.
#
#   ./deck-usb.sh                               # ports 8000 and 8080
#   DECK_PORTS="8000 8080 5173" ./deck-usb.sh   # also Vite's dev server
set -uo pipefail

ADB="${ADB:-$(command -v adb || echo /opt/homebrew/bin/adb)}"
read -r -a PORTS <<< "${DECK_PORTS:-8000 8080}"
INTERVAL="${DECK_USB_INTERVAL:-2}"

if [ ! -x "$ADB" ]; then
    echo "[deck-usb] adb not found at '$ADB'. Install it with: brew install android-platform-tools" >&2
    exit 1
fi

log() { echo "[deck-usb] $(date '+%H:%M:%S') $*"; }

echo "[deck-usb] using $ADB, ports: ${PORTS[*]}, checking every ${INTERVAL}s"

connected=0

while true; do
    if ! "$ADB" get-state >/dev/null 2>&1; then
        [ "$connected" = 1 ] && log "tablet disconnected"
        connected=0
        "$ADB" wait-for-device 2>/dev/null
        log "tablet connected"
        connected=1
    fi

    # Re-apply only what is actually missing, so a healthy tunnel is untouched.
    list=$("$ADB" reverse --list 2>/dev/null || true)
    missing=()
    for p in "${PORTS[@]}"; do
        case "$list" in
            *"tcp:$p tcp:$p"*) ;;
            *) missing+=("$p") ;;
        esac
    done

    if [ "${#missing[@]}" -gt 0 ]; then
        applied=()
        for p in "${missing[@]}"; do
            "$ADB" reverse "tcp:$p" "tcp:$p" >/dev/null 2>&1 && applied+=("$p")
        done
        [ "${#applied[@]}" -gt 0 ] && log "reverse applied on ${applied[*]}"
    fi

    sleep "$INTERVAL"
done
