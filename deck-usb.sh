#!/usr/bin/env bash
# Keeps `adb reverse` alive for Mac Deck over USB-C.
#
# The reverse tunnel is lost whenever the cable is unplugged, the tablet
# reboots or the Mac sleeps, so this waits for the tablet and re-applies it
# each time it comes back.
#
#   ./deck-usb.sh                          # ports 8000 and 8080
#   DECK_PORTS="8000 8080 5173" ./deck-usb.sh   # also Vite's dev server
set -uo pipefail

ADB="${ADB:-$(command -v adb || echo /opt/homebrew/bin/adb)}"
read -r -a PORTS <<< "${DECK_PORTS:-8000 8080}"

if [ ! -x "$ADB" ]; then
    echo "[deck-usb] adb not found at '$ADB'. Install it with: brew install android-platform-tools" >&2
    exit 1
fi

echo "[deck-usb] using $ADB, ports: ${PORTS[*]}"
echo "[deck-usb] waiting for tablet..."

while true; do
    "$ADB" wait-for-device 2>/dev/null

    for p in "${PORTS[@]}"; do
        "$ADB" reverse "tcp:$p" "tcp:$p" >/dev/null 2>&1
    done
    echo "[deck-usb] $(date '+%H:%M:%S') reverse active on ${PORTS[*]}"

    # Stay here while the device is connected; loop back when it disappears.
    while "$ADB" get-state >/dev/null 2>&1; do
        sleep 3
    done
    echo "[deck-usb] $(date '+%H:%M:%S') tablet disconnected"
done
