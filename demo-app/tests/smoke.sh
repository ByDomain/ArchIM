#!/usr/bin/env bash
# Smoke test of the demo's image (ADR 0019): from the root of the repository, with Docker Compose,
#   demo-app/tests/smoke.sh
# starts Access, then builds the demo's image and starts it next to it (compose.yaml, profile `apps`), and signs in as a
# browser does, with a jar of cookies. Checks that:
# - the demo answers /health, and sends someone not signed in to sign in, at the provider (authorization code with
#   PKCE, the browser's address of Keycloak);
# - the provider sends the browser back with a code, which the demo exchanges for the person's tokens, and the first
#   page greets the first administrator of Access (anna@example.com of the realm) with their account as Access tells it;
# - signing out takes the token of the demo's own form, and ends the session at the provider too: the next sign-in asks
#   for the password again.
set -euo pipefail

demo="http://localhost:55090"
access=(access-api access-commands access-party-events access-provider-directory access-public-events access-republication)
jar=$(mktemp)
trap 'rm -f "$jar"' EXIT

compose() { docker compose --profile apps "$@"; }
fail() {
    echo "FAILED: $*" >&2
    compose ps -a >&2
    compose logs --no-color --tail 50 demo access-api >&2
    exit 1
}
step() { echo "- $*"; }
browse() { curl -sS -c "$jar" -b "$jar" "$@"; }
# where an answer sends the browser, and its status
redirect() { browse -o /dev/null -w '%{http_code} %{redirect_url}\n' "$@"; }

step "Access's database"
# a PostgreSQL volume made before Access had its database (docker/postgres/init runs on an empty volume only)
compose up -d --wait postgres >/dev/null || fail "PostgreSQL did not start"
compose exec -T postgres psql -U archim -d archim -tAc "SELECT 1 FROM pg_database WHERE datname = 'archim_access'" | grep -q 1 ||
    compose exec -T postgres psql -U archim -d archim -c 'CREATE DATABASE archim_access OWNER archim' >/dev/null

step "Access, deployed first, and the demo"
compose up -d --build --wait "${access[@]}" demo || fail "Access or the demo did not start"

step "/health"
[ "$(browse -o /dev/null -w '%{http_code}' "$demo/health")" = 200 ] || fail "the demo is not healthy"

step "someone not signed in is sent to sign in, at the provider"
read -r status location < <(redirect "$demo/")
[ "$status" = 302 ] && [ "$location" = "$demo/sign-in" ] || fail "the first page answered $status $location, not a redirect to sign in"
read -r status authorisation < <(redirect "$demo/sign-in")
[ "$status" = 302 ] || fail "signing in answered $status, not a redirect to the provider"
[[ "$authorisation" == http://localhost:55480/realms/archim/protocol/openid-connect/auth\?* ]] ||
    fail "signing in sends the browser to $authorisation, not to the provider's authorisation"
[[ "$authorisation" == *code_challenge_method=S256* && "$authorisation" == *client_id=archim-demo* ]] ||
    fail "the sign-in asks for no code with PKCE as archim-demo: $authorisation"

step "the person signs in at the provider and is back with a code"
form=$(browse "$authorisation" | grep -o 'action="[^"]*"' | head -1 | sed 's/^action="//; s/"$//; s/&amp;/\&/g')
[ -n "$form" ] || fail "the provider shows no sign-in form"
read -r status callback < <(redirect --data-urlencode username=anna@example.com --data-urlencode password=anna-password "$form")
[[ "$callback" == "$demo/sign-in/callback?"*code=* ]] || fail "the provider sent the browser to $callback, not back to the demo with a code"
read -r status location < <(redirect "$callback")
[ "$status" = 302 ] && [ "$location" = "$demo/" ] || fail "the end of the sign-in answered $status $location, not a redirect to the first page"

step "the first page greets the first administrator with their account in Access"
page=$(browse "$demo/")
grep -q 'Hello, Anna Example' <<<"$page" || fail "the first page greets nobody: $page"
grep -q 'http://localhost:55480/realms/archim' <<<"$page" || fail "the account is not of the provider's issuer: $page"
grep -q 'administrator.*everywhere' <<<"$page" || fail "the account holds no administrator everywhere: $page"

step "only the demo's own form signs out"
read -r status location < <(redirect "$demo/sign-out")
[ "$location" != "${location#http://localhost:55480/}" ] && fail "a sign-out without the form's token reached the provider: $location"
read -r status location < <(redirect -X POST "$demo/sign-out")
[ "$location" != "${location#http://localhost:55480/}" ] && fail "a sign-out posted without the form's token reached the provider: $location"
grep -q 'Hello, Anna Example' <<<"$(browse "$demo/")" || fail "a sign-out without the form's token signed the person out"

step "signing out ends the session at the provider too"
csrf=$(browse "$demo/" | sed -n 's/.*name="_csrf_token" value="\([^"]*\)".*/\1/p')
[ -n "$csrf" ] || fail "the first page has no sign-out form"
read -r status end < <(redirect --data-urlencode "_csrf_token=$csrf" "$demo/sign-out")
[[ "$end" == http://localhost:55480/realms/archim/protocol/openid-connect/logout\?*id_token_hint=* ]] ||
    fail "signing out sends the browser to $end, not to the provider's end of session"
read -r status location < <(redirect "$end")
[ "$location" = "$demo/" ] || fail "the provider sent the browser to $location after signing out, not to the demo"
read -r status location < <(redirect "$demo/")
[ "$location" = "$demo/sign-in" ] || fail "after signing out the first page answered $status $location"
read -r status authorisation < <(redirect "$demo/sign-in")
browse "$authorisation" | grep -q 'name="password"' || fail "the provider signs the person in again without their password"

echo "OK"
