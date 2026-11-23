#!/usr/bin/env bash
# Clear every Laravel cache for the project.
source "$(dirname "$0")/_lib.sh"

cd "$PROJECT_DIR" || { echo "no such dir: $PROJECT_DIR"; exit 1; }
"$PHP" artisan optimize:clear 2>&1 | tail -3
