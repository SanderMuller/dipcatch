#!/usr/bin/env bash
# Lint, type-check and test the browser extension in extension/.
#
# Runs only when something under extension/ differs from origin/main (or is
# uncommitted), so a PHP-only change does not pay for a Node install. Pass
# --force to run regardless.
set -euo pipefail

root="$(git rev-parse --show-toplevel)"
cd "$root"

if [[ "${1:-}" != "--force" ]]; then
    base="$(git merge-base HEAD origin/main 2>/dev/null || echo HEAD)"

    if git diff --quiet "$base" -- extension && [[ -z "$(git ls-files --others --exclude-standard extension)" ]]; then
        echo "extension/ unchanged since ${base:0:12}; nothing to check."
        exit 0
    fi
fi

cd extension

if [[ ! -d node_modules ]]; then
    corepack yarn install --frozen-lockfile
fi

corepack yarn -s lint
corepack yarn -s compile
corepack yarn -s test
