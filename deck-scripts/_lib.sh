#!/usr/bin/env bash
# Shared helpers for Mac Deck scripts.
#
# Scripts are run by ActionRunner as `bash <scripts_path>/<name>.sh` with no
# arguments and no TTY: stdout/stderr are captured and shown in the deck footer.
# Anything long-running or interactive should open a Terminal window instead of
# blocking the request (see open_in_terminal).
set -uo pipefail

: "${HOME:?HOME is unset - the deck server should pass it, see App\\Support\\ProcessEnvironment}"

# The project these scripts act on. Override in .env via DECK_PROJECT_DIR.
PROJECT_DIR="${DECK_PROJECT_DIR:-$HOME/Herd/macdeck}"

# Herd's PHP CLI, which is what `php` resolves to in Terminal.
PHP="${DECK_PHP:-$(command -v php || echo /usr/bin/php)}"

# Run a command in a new Terminal window and return immediately.
open_in_terminal() {
    local cmd="$1"
    /usr/bin/osascript \
        -e 'on run argv' \
        -e '  tell application "Terminal"' \
        -e '    activate' \
        -e '    do script (item 1 of argv)' \
        -e '  end tell' \
        -e 'end run' \
        -- "$cmd" >/dev/null
}
