#!/usr/bin/env bash
# Open a tinker REPL in a new Terminal window.
source "$(dirname "$0")/_lib.sh"

open_in_terminal "cd '$PROJECT_DIR' && '$PHP' artisan tinker"
echo "tinker opening in Terminal — $PROJECT_DIR"
