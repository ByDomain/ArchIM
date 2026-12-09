#!/usr/bin/env bash
# Smoke test of Party's image (ADR 0024): from the root of the repository, with Docker Compose,
#   packages/party-app/tests/smoke.sh
# builds the image and starts Party's processes next to PostgreSQL and RabbitMQ (compose.yaml, profile `apps`), then
# checks that:
# - the migrations ran to the end (twice: a later deployment runs them again) and created Ecotone's tables;
# - the API answers /health and /ready, and registers and reads a person;
# - the public event of the registration reaches the broker through the outbox;
# - every consumer is still running.
# Leaves the processes running; `docker compose --profile apps down` stops them.
set -euo pipefail

api="http://localhost:${ARCHIM_PARTY_PORT:-55081}"
broker="http://localhost:${ARCHIM_AMQP_UI_PORT:-55673}/api"
consumers=(party-commands party-public-events party-republication party-replies-outbox party-replies)
queue=smoke_party_public_events

compose() { docker compose --profile apps "$@"; }
fail() {
    echo "FAILED: $*" >&2
    compose ps -a >&2
    compose logs --no-color --tail 50 party-migrate party-api "${consumers[@]}" >&2
    exit 1
}
step() { echo "- $*"; }

step "build and start"
compose up -d --build --wait party-api "${consumers[@]}" || fail "Party's processes did not start"

step "the migrations ran to the end, and run again"
[ "$(compose ps -a party-migrate --format '{{.ExitCode}}')" = 0 ] || fail "the migrations failed"
compose run --rm --no-deps party-migrate >/dev/null || fail "the migrations failed on a migrated database"
status=$(compose run --rm --no-deps party-migrate bin/console ecotone:migration:database:setup) ||
    fail "the status of Ecotone's tables cannot be read"
grep -q '| Yes ' <<<"$status" || fail "no table of Ecotone reported"
! grep -q '| No ' <<<"$status" || fail "the migrations left Ecotone's tables uncreated"

step "/health and /ready"
curl -fsS "$api/health" | grep -q '"status":"up"' || fail "/health"
curl -fsS "$api/ready" | grep -q '"status":"ready"' || fail "/ready"

step "a queue following the Distributed Bus"
curl -fsS -u archim:archim -X PUT -H 'Content-Type: application/json' -d '{"durable":true}' "$broker/queues/%2f/$queue" >/dev/null
curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue/contents" >/dev/null
curl -fsS -u archim:archim -X POST -H 'Content-Type: application/json' -d '{"routing_key":"#"}' "$broker/bindings/%2f/e/ecotone.distributed/q/$queue" >/dev/null
trap 'curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue" >/dev/null || true' EXIT

step "register and read a person"
party=$(cat /proc/sys/kernel/random/uuid)
location=$(curl -fsS -D - -o /dev/null -X PUT -H 'Content-Type: application/json' -d '{"kind":"person","firstName":"Ewa","lastName":"Nowak"}' "$api/party/v1/parties/$party" | tr -d '\r' | awk 'tolower($1) == "location:" {print $2}')
[ "$location" = "/party/v1/parties/$party" ] || fail "no Location for the registered person"
curl -fsS "$api$location" | grep -q '"Ewa Nowak"' || fail "the registered person cannot be read"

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
