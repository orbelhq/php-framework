#!/usr/bin/env bash
# Fails when a pull request grows the legacy debt, read from the settings PHPStan resolves on both sides: a function
# added to orbel.legacy, a dependency added to orbel.legacyModules, or a path that PHPStan no longer analyses.
# Usage: legacy-shrinks.sh <base ref>, from the project folder with its dependencies installed.
set -euo pipefail

base_ref=$1
php=${PHP:-php}
base=$(mktemp -d)
trap 'git worktree remove --force "$base/tree" >/dev/null 2>&1 || true; rm -rf "$base"' EXIT

git worktree add --detach "$base/tree" "$base_ref" >/dev/null 2>&1
if [ ! -f "$base/tree/extension.neon" ]; then
    echo "The base branch has no Orbel rules yet: this pull request starts the legacy list."
    exit 0
fi

ln -s "$PWD/vendor" "$base/tree/vendor"
(cd "$base/tree" && $php vendor/bin/phpstan dump-parameters --json 2>/dev/null) > "$base/base.json"
$php vendor/bin/phpstan dump-parameters --json 2>/dev/null > "$base/head.json"

grown=$(jq -rn --slurpfile base "$base/base.json" --slurpfile head "$base/head.json" \
    --arg baseRoot "$base/tree/" --arg headRoot "$PWD/" '
    def dependencies: [.orbel.legacyModules | to_entries[] | .key as $module | .value[] | "\($module) uses \(.)"];
    def analysed($root): [.paths[] | ltrimstr($root)];
    ($head[0].orbel.legacy - $base[0].orbel.legacy | map("legacy function added: " + .))
    + (($head[0] | dependencies) - ($base[0] | dependencies) | map("legacy dependency added: " + .))
    + (($base[0] | analysed($baseRoot)) - ($head[0] | analysed($headRoot)) | map("path no longer analysed: " + .))
    | .[]')

if [ -n "$grown" ]; then
    echo "::error::The legacy debt grows: bring the code to the limits instead."
    echo "$grown"
    exit 1
fi

echo "The legacy debt does not grow."
