#!/usr/bin/env bash
# Smoke test of Product's image (ADR 0024): from the root of the repository, with Docker Compose,
#   packages/product-app/tests/smoke.sh
# builds the image and starts Product's processes next to PostgreSQL, RabbitMQ, Keycloak and Access (compose.yaml,
# profile `apps`), then checks that:
# - the migrations and the deploy step ran to the end (twice: a later deployment runs them again) and created
#   Ecotone's tables;
# - the API answers /health and /ready, and refuses a request without an access token;
# - with Access's history re-published to Product and Product's catalogue forwarded to Access, the first administrator
#   of Access (anna@example.com of the realm), holding Product's permissions through the administrator role, drafts,
#   publishes and reads definitions with a token Keycloak issued (its keys found by discovery);
# - the public event of the publication reaches the broker through the outbox;
# - a withdrawal ends the definition's relationship through the consumer of product.housekeeping;
# - every consumer is still running.
# Leaves the processes running; `docker compose --profile apps down` stops them.
set -euo pipefail

api="http://localhost:${ARCHIM_PRODUCT_PORT:-55083}"
broker="http://localhost:${ARCHIM_AMQP_UI_PORT:-55673}/api"
consumers=(product-commands product-housekeeping product-public-events product-republication product-access-events product-catalogues)
access=(access-api access-commands access-party-events access-provider-directory access-public-events access-republication)
queue=smoke_product_public_events

compose() { docker compose --profile apps "$@"; }
fail() {
    echo "FAILED: $*" >&2
    compose ps -a >&2
    compose logs --no-color --tail 50 product-migrate product-api "${consumers[@]}" >&2
    exit 1
}
step() { echo "- $*"; }

step "Product's and Access's databases"
# a PostgreSQL volume made before a module had its database (docker/postgres/init runs on an empty volume only)
compose up -d --wait postgres >/dev/null || fail "PostgreSQL did not start"
for database in archim_product archim_access; do
    compose exec -T postgres psql -U archim -d archim -tAc "SELECT 1 FROM pg_database WHERE datname = '$database'" | grep -q 1 ||
        compose exec -T postgres psql -U archim -d archim -c "CREATE DATABASE $database OWNER archim" >/dev/null
done

step "build and start, next to Access"
compose up -d --build --wait "${access[@]}" product-api "${consumers[@]}" || fail "the processes did not start"

step "the migrations and the deploy step ran to the end, and run again"
[ "$(compose ps -a product-migrate --format '{{.ExitCode}}')" = 0 ] || fail "the migrations or the deploy step failed"
compose run --rm --no-deps product-migrate >/dev/null || fail "the migrations or the deploy step failed on a deployed database"
status=$(compose run --rm --no-deps product-migrate bin/console ecotone:migration:database:setup) ||
    fail "the status of Ecotone's tables cannot be read"
grep -q '| Yes ' <<<"$status" || fail "no table of Ecotone reported"
! grep -q '| No ' <<<"$status" || fail "the migrations left Ecotone's tables uncreated"

step "/health and /ready"
curl -fsS "$api/health" | grep -q '"status":"up"' || fail "/health"
curl -fsS "$api/ready" | grep -q '"status":"ready"' || fail "/ready"

step "no access token, nothing"
headers=$(curl -sS -D - -o /dev/null "$api/product/v1/definitions" | tr -d '\r')
grep -q '^HTTP/[0-9.]* 401' <<<"$headers" || fail "a request without a token was not refused with 401"
grep -qi '^www-authenticate: Bearer' <<<"$headers" || fail "no Bearer challenge"

step "Access's history re-published to Product"
compose run --rm --no-deps access-migrate bin/console archim:republish product \
    public.access.account_registered public.access.account_activated public.access.account_suspended \
    public.access.account_linked_to_party public.access.role_defined public.access.role_permissions_changed \
    public.access.role_removed public.access.role_granted public.access.role_revoked >/dev/null ||
    fail "Access's history cannot be re-published to Product"

step "the first administrator of Access is let in once Access and Product told each other"
field() { sed -n "s/.*\"$1\":\"\([^\"]*\)\".*/\1/p"; }
# Keycloak as the processes reach it, inside the network; whichever address a token is asked for at, it names the
# issuer Product trusts
token=$(compose exec -T product-api curl -fsS -d grant_type=password -d client_id=archim-test -d username=anna@example.com \
    -d password=anna-password http://keycloak:8080/realms/archim/protocol/openid-connect/token | field access_token)
[ -n "$token" ] || fail "Keycloak issued no access token"
for _ in $(seq 60); do
    status=$(curl -sS -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $token" "$api/product/v1/definitions")
    [ "$status" = 200 ] && break
    sleep 1
done
[ "$status" = 200 ] || fail "GET /product/v1/definitions answered $status to the first administrator, not 200"

step "a queue following the Distributed Bus"
curl -fsS -u archim:archim -X PUT -H 'Content-Type: application/json' -d '{"durable":true}' "$broker/queues/%2f/$queue" >/dev/null
curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue/contents" >/dev/null
curl -fsS -u archim:archim -X POST -H 'Content-Type: application/json' -d '{"routing_key":"#"}' "$broker/bindings/%2f/e/ecotone.distributed/q/$queue" >/dev/null
trap 'curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue" >/dev/null || true' EXIT

step "draft, publish and read two product types"
send() { curl -fsS -H "Authorization: Bearer $token" -H 'Content-Type: application/json' "$@"; }
pen=$(cat /proc/sys/kernel/random/uuid)
refill=$(cat /proc/sys/kernel/random/uuid)
for product in "$pen" "$refill"; do
    send -X PUT -o /dev/null -d '{"kind":"PRODUCT_TYPE","id":{"type":"UUID","value":"'"$product"'"},"name":"Smoke '"$product"'","description":"A product of the smoke test","metadata":[],"applicability":{"type":"alwaysTrue"},"trackingStrategy":"IDENTICAL","preferredUnit":{"symbol":"pcs","name":"pieces"},"features":[]}' \
        "$api/product/v1/definitions/$product/draft" || fail "the draft of $product was not defined"
    location=$(send -D - -o /dev/null -X POST -d '{"validFrom":"2026-01-01T00:00:00+00:00"}' "$api/product/v1/definitions/$product/versions" | tr -d '\r' | awk 'tolower($1) == "location:" {print $2}')
    [ "$location" = "/product/v1/definitions/$product/versions/1" ] || fail "no Location for the published version of $product"
done
send "$api/product/v1/definitions/$pen" | grep -q '"versionNumber":1' || fail "the published version cannot be read"

step "the public event reaches the broker"
for _ in $(seq 30); do
    # the broker's statistics come a few seconds late: no count yet reads as none
    messages=$(curl -fsS -u archim:archim "$broker/queues/%2f/$queue" | grep -o '"messages":[0-9]*' | head -1 | cut -d: -f2 || true)
    [ "${messages:-0}" -gt 0 ] && break
    sleep 1
done
[ "${messages:-0}" -gt 0 ] || fail "no public event reached the broker"

step "a withdrawal ends the definition's relationship through product.housekeeping"
relationship=$(cat /proc/sys/kernel/random/uuid)
send -X PUT -o /dev/null -d '{"from":{"type":"UUID","value":"'"$pen"'"},"type":"CONSISTS_OF","to":{"type":"UUID","value":"'"$refill"'"},"quantity":{"amount":"1","unit":{"symbol":"pcs","name":"pieces"}}}' \
    "$api/product/v1/relationships/$relationship" || fail "the relationship was not added"
send -X PUT -o /dev/null -d '{"withdrawnFrom":"2027-01-01T00:00:00+00:00"}' "$api/product/v1/definitions/$pen/withdrawal" ||
    fail "the definition was not withdrawn"
for _ in $(seq 30); do
    ended=$(send "$api/product/v1/relationships/$relationship" | field validTo)
    [ -n "$ended" ] && break
    sleep 1
done
[ "$ended" = "2026-12-31T23:59:59.999999+00:00" ] || fail "the relationship was not ended with the definition (validTo: ${ended:-none})"

step "every consumer is running"
for consumer in "${consumers[@]}"; do
    [ "$(compose ps "$consumer" --format '{{.State}}')" = running ] || fail "$consumer is not running"
done

echo "OK"
