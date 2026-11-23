#!/usr/bin/env bash
# Start `php artisan serve` for the project in a new Terminal window.
source "$(dirname "$0")/_lib.sh"

open_in_terminal "cd '$PROJECT_DIR' && '$PHP' artisan serve"
echo "artisan serve starting in Terminal — $PROJECT_DIR"
