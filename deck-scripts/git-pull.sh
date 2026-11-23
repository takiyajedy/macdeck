#!/usr/bin/env bash
# Fast-forward the project's current branch.
source "$(dirname "$0")/_lib.sh"

cd "$PROJECT_DIR" || { echo "no such dir: $PROJECT_DIR"; exit 1; }
git pull --ff-only 2>&1 | tail -3
