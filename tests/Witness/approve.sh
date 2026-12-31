#!/bin/sh
# Writes `approved.json` in each witness, as `orbel approve` does. The folder `approvals` keeps its own.
set -eu
cd "$(dirname "$0")"

hash() { sha256sum "$1" | cut -d ' ' -f 1; }

list_code() {
    if [ -f composer.lock ]; then echo composer.lock; fi
    if [ -d src ]; then find src -name '.?*' -prune -o -type f -print; fi
}

hash_code() {
    list_code | LC_ALL=C sort | while read -r file; do
        printf '%s\0%s\n' "$file" "$(hash "$file")"
    done | hash -
}

hash_migrations() {
    find migrations -maxdepth 1 -name '*.sql' 2>/dev/null | sort | while read -r file; do
        printf '"%s":"%s"\n' "$(basename "$file")" "$(hash "$file")"
    done | paste -s -d , -
}

find . -name vendor -prune -o -path ./approvals -prune -o -name program -type f -print | while read -r program; do
    (
        cd "$(dirname "$program")"
        printf '{"code":"%s","migrations":{%s}}\n' "$(hash_code)" "$(hash_migrations)" > approved.json
    )
done
