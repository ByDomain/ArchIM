#!/usr/bin/env bash
# Smoke test of Access's image (ADR 0024): from the root of the repository, with Docker Compose,
#   packages/access-app/tests/smoke.sh
# builds the image and starts Access's processes next to PostgreSQL, RabbitMQ and Keycloak (compose.yaml, profile
# `apps`), then checks that:
# - the migrations and the deploy step ran to the end (twice: a later deployment runs them again) and created Ecotone's
#   tables;
# - the API answers /health and /ready;
# - GET /access/v1/me refuses a request without an access token, and registers the subject of a token Keycloak issued
#   to a user made for the run, removed at the end (its keys found by discovery), once;
# - the administration of accounts, behind the same firewall, refuses that user, who holds no role;
# - the first administrator the deployment names (anna@example.com of the realm) administers Access, and an invitation
#   goes through the realm's directory: Keycloak holds the person invited, removed at the end;
# - the public event of the registration reaches the broker through the outbox;
# - every consumer is still running.
# Leaves the processes running; `docker compose --profile apps down` stops them.
set -euo pipefail

api="http://localhost:${ARCHIM_ACCESS_PORT:-55082}"
broker="http://localhost:${ARCHIM_AMQP_UI_PORT:-55673}/api"
consumers=(access-commands access-party-events access-provider-directory access-public-events access-republication)
queue=smoke_access_public_events

compose() { docker compose --profile apps "$@"; }
fail() {
    echo "FAILED: $*" >&2
    compose ps -a >&2
    compose logs --no-color --tail 50 access-migrate access-api "${consumers[@]}" >&2
    exit 1
}
step() { echo "- $*"; }

step "Access's database"
# a PostgreSQL volume made before Access had its database (docker/postgres/init runs on an empty volume only)
compose up -d --wait postgres >/dev/null || fail "PostgreSQL did not start"
compose exec -T postgres psql -U archim -d archim -tAc "SELECT 1 FROM pg_database WHERE datname = 'archim_access'" | grep -q 1 ||
    compose exec -T postgres psql -U archim -d archim -c 'CREATE DATABASE archim_access OWNER archim' >/dev/null

step "build and start"
compose up -d --build --wait access-api "${consumers[@]}" || fail "Access's processes did not start"

step "the migrations and the deploy step ran to the end, and run again"
[ "$(compose ps -a access-migrate --format '{{.ExitCode}}')" = 0 ] || fail "the migrations or the deploy step failed"
compose run --rm --no-deps access-migrate >/dev/null || fail "the migrations or the deploy step failed on a deployed database"
status=$(compose run --rm --no-deps access-migrate bin/console ecotone:migration:database:setup) ||
    fail "the status of Ecotone's tables cannot be read"
grep -q '| Yes ' <<<"$status" || fail "no table of Ecotone reported"
! grep -q '| No ' <<<"$status" || fail "the migrations left Ecotone's tables uncreated"

step "/health and /ready"
curl -fsS "$api/health" | grep -q '"status":"up"' || fail "/health"
curl -fsS "$api/ready" | grep -q '"status":"ready"' || fail "/ready"

step "no access token, no account"
headers=$(curl -sS -D - -o /dev/null "$api/access/v1/me" | tr -d '\r')
grep -q '^HTTP/[0-9.]* 401' <<<"$headers" || fail "a request without a token was not refused with 401"
grep -qi '^www-authenticate: Bearer' <<<"$headers" || fail "no Bearer challenge"

step "a queue following the Distributed Bus"
curl -fsS -u archim:archim -X PUT -H 'Content-Type: application/json' -d '{"durable":true}' "$broker/queues/%2f/$queue" >/dev/null
curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue/contents" >/dev/null
curl -fsS -u archim:archim -X POST -H 'Content-Type: application/json' -d '{"routing_key":"#"}' "$broker/bindings/%2f/e/ecotone.distributed/q/$queue" >/dev/null
trap 'curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue" >/dev/null || true' EXIT

# Keycloak as the processes reach it, inside the network; whichever address a token is asked for at, it names the
# issuer Access trusts
keycloak() { compose exec -T access-api curl -fsS "$@"; }
kc=http://keycloak:8080
# the issuer every token names, the address the host reaches Keycloak at
issuer=http://localhost:55480/realms/archim
field() { sed -n "s/.*\"$1\":\"\([^\"]*\)\".*/\1/p"; }

step "a new user of the test realm, so that its first sign-in is a first one wherever the database comes from"
admin=$(keycloak -d grant_type=password -d client_id=admin-cli -d username=admin -d password=admin \
    "$kc/realms/master/protocol/openid-connect/token" | field access_token)
[ -n "$admin" ] || fail "Keycloak's administrator cannot sign in"
user="smoke-$(cat /proc/sys/kernel/random/uuid)@example.com"
keycloak -o /dev/null -H "Authorization: Bearer $admin" -H 'Content-Type: application/json' \
    -d "{\"username\":\"$user\",\"email\":\"$user\",\"emailVerified\":true,\"firstName\":\"Smoke\",\"lastName\":\"Test\",\"enabled\":true,\"credentials\":[{\"type\":\"password\",\"value\":\"smoke-password\",\"temporary\":false}]}" \
    "$kc/admin/realms/archim/users" || fail "the user cannot be created"
invited="smoke-invited-$(cat /proc/sys/kernel/random/uuid)@example.com"
remove_user() {
    id=$(keycloak -H "Authorization: Bearer $admin" "$kc/admin/realms/archim/users?exact=true&username=$1" | field id | head -1)
    [ -z "$id" ] || keycloak -X DELETE -H "Authorization: Bearer $admin" "$kc/admin/realms/archim/users/$id" || true
}
cleanup_user() { remove_user "$user"; remove_user "$invited"; }
trap 'cleanup_user; curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue" >/dev/null || true' EXIT

step "the user signs in"
token=$(keycloak -d grant_type=password -d client_id=archim-test -d "username=$user" -d password=smoke-password \
    "$kc/realms/archim/protocol/openid-connect/token" | field access_token)
[ -n "$token" ] || fail "Keycloak issued no access token"

step "the subject is registered at its first call, and found at the next"
account=$(curl -fsS -H "Authorization: Bearer $token" "$api/access/v1/me") || fail "the signed-in subject got no account"
grep -q '"issuer":"http:\\/\\/localhost:55480\\/realms\\/archim"' <<<"$account" || fail "the account is not of Keycloak's issuer: $account"
grep -q '"kind":"person"' <<<"$account" || fail "the account is not a person's: $account"
curl -fsS -H "Authorization: Bearer $token" "$api/access/v1/me" | grep -q '"accountId"' || fail "a second call found no account"

step "the administration refuses an account holding no role"
status=$(curl -sS -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $token" "$api/access/v1/accounts")
[ "$status" = 403 ] || fail "GET /access/v1/accounts answered $status to an account holding no role, not 403"

step "the first administrator administers Access, and invites through Keycloak"
root=$(keycloak -d grant_type=password -d client_id=archim-test -d username=anna@example.com -d password=anna-password \
    "$kc/realms/archim/protocol/openid-connect/token" | field access_token)
[ -n "$root" ] || fail "the first administrator cannot sign in"
status=$(curl -sS -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $root" "$api/access/v1/accounts")
[ "$status" = 200 ] || fail "GET /access/v1/accounts answered $status to the first administrator, not 200"
status=$(curl -sS -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $root" -H 'Content-Type: application/json' \
    -d "{\"issuer\":\"$issuer\",\"email\":\"$invited\"}" "$api/access/v1/invitations")
[ "$status" = 200 ] || fail "the invitation answered $status, not 200"
keycloak -H "Authorization: Bearer $admin" "$kc/admin/realms/archim/users?exact=true&email=$invited" | grep -q '"id"' ||
    fail "Keycloak holds no person invited"

step "the public event reaches the broker"
for _ in $(seq 30); do
    # the broker's statistics come a few seconds late: no count yet reads as none
    messages=$(curl -fsS -u archim:archim "$broker/queues/%2f/$queue" | grep -o '"messages":[0-9]*' | head -1 | cut -d: -f2 || true)
    [ "${messages:-0}" -gt 0 ] && break
    sleep 1
done
[ "${messages:-0}" -gt 0 ] || fail "no public event reached the broker"

step "every consumer is running"
for consumer in "${consumers[@]}"; do
    [ "$(compose ps "$consumer" --format '{{.State}}')" = running ] || fail "$consumer is not running"
done

echo "OK"
