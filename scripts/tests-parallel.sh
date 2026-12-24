#!/usr/bin/env bash
# Alle Testdateien gleichzeitig (je Kern eine), jede mit eigener Datenbank im Speicher und eigenem Testspeicher.
set -euo pipefail
cd "$(dirname "$0")/.."
protokolle=$(mktemp -d)
trap 'rm -rf "$protokolle"' EXIT
php artisan config:clear --quiet
i=0
if ! find tests -name '*Test.php' -print0 | sort -z | while IFS= read -r -d '' datei; do i=$((i + 1)); printf '%s\0%s\0' "$i" "$datei"; done \
    | xargs -0 -n 2 -P "${KERNE:-$(nproc)}" sh -c 'LARAVEL_PARALLEL_TESTING=1 TEST_TOKEN="$2" vendor/bin/phpunit --no-progress "$3" > "$1/$2" 2>&1 || { cat "$1/$2"; exit 1; }' sh "$protokolle"; then
    echo 'Mindestens eine Testdatei ist fehlgeschlagen.' >&2
    exit 1
fi
tail -q -n 1 "$protokolle"/*
