#!/usr/bin/env bash
# The lock of every runtime package (packages/*-app, or those given) records the archim/* packages as they are
# (ADR 0016): `composer update 'archim/*'` must leave it as it is, apart from `plugin-api-version`, which only records
# the version of Composer that wrote it. Run with `composer app-locks` after changing the composer.json of any package;
# CI runs it in the app job. A stale lock is refreshed in place and reported, so that it can be committed.
set -euo pipefail

cd "$(dirname "$0")"
apps=("$@")
[ ${#apps[@]} -gt 0 ] || apps=(packages/*-app)

normalised() { jq -S 'del(."plugin-api-version")' "$1"; }

stale=()
for app in "${apps[@]}"; do
    before=$(normalised "$app/composer.lock")
    composer update 'archim/*' -d "$app" --no-install --no-interaction --no-progress --quiet
    if ! diff -u <(echo "$before") <(normalised "$app/composer.lock"); then
        stale+=("$app")
    fi
done

if [ ${#stale[@]} -gt 0 ]; then
    echo "Refreshed, to be committed: ${stale[*]/%//composer.lock}" >&2
    exit 1
fi
echo "Every app's lock records the packages as they are."
