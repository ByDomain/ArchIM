#!/usr/bin/env bash
# Smoke test of Ordering's image (ADR 0024): from the root of the repository, with Docker Compose,
#   packages/ordering-app/tests/smoke.sh
# starts Access, then, as a module deployed after it, builds the image and starts Ordering's processes next to it
# (compose.yaml, profile `apps`), each module in its own deployment, telling the other only through the broker. The
# smoke test is the fulfiller of the orders' process, in a deployment of its own: it reads Ordering's public events
# from a queue of the broker, and reports progress over the Distributed Bus, as a module of another deployment does.
# Checks that:
# - the migrations and the deploy step ran to the end (twice: a later deployment runs them again) and created
#   Ecotone's tables;
# - the API answers /health and /ready, and refuses a request without an access token;
# - with Access's history re-published to Ordering and its catalogue forwarded to Access, the first administrator of
#   Access (anna@example.com of the realm) is let in with a token Keycloak issued;
# - an order placed and confirmed reaches the fulfiller through the broker (`public.ordering.order_confirmed`), as do
#   a line removed from it with a reason and a cancellation of another;
# - the fulfiller's progress, sent over the broker, moves the order to processing, then fulfilled; a failure cancels
#   another order with the fulfiller's issues;
# - every consumer is still running.
# Leaves the processes running; `docker compose --profile apps down` stops them.
set -euo pipefail

api="http://localhost:${ARCHIM_ORDERING_PORT:-55087}"
broker="http://localhost:${ARCHIM_AMQP_UI_PORT:-55673}/api"
consumers=(ordering-commands ordering-replies-outbox ordering-replies ordering-public-events ordering-access-events
    ordering-catalogues)
access=(access-api access-commands access-party-events access-provider-directory access-public-events access-republication)
queue=smoke_ordering_public_events
access_events=(public.access.account_registered public.access.account_activated public.access.account_suspended
    public.access.account_linked_to_party public.access.role_defined public.access.role_permissions_changed
    public.access.role_removed public.access.role_granted public.access.role_revoked)

compose() { docker compose --profile apps "$@"; }
fail() {
    echo "FAILED: $*" >&2
    compose ps -a >&2
    compose logs --no-color --tail 50 ordering-migrate ordering-api "${consumers[@]}" >&2
    exit 1
}
step() { echo "- $*"; }
field() { sed -n "s/.*\"$1\":\"\([^\"]*\)\".*/\1/p"; }
uuid() { cat /proc/sys/kernel/random/uuid; }
# until the request answers the status, at most a minute
answers() {
    local expected=$1 status
    shift
    for _ in $(seq 60); do
        status=$(curl -sS -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $token" -H 'Content-Type: application/json' "$@")
        [ "$status" = "$expected" ] && return 0
        sleep 1
    done
    echo "$status"
    return 1
}
# until the body of the GET matches the extended regular expression, at most a minute
tells() {
    local pattern=$1 url=$2
    for _ in $(seq 60); do
        curl -fsS -H "Authorization: Bearer $token" "$url" | grep -Eq "$pattern" && return 0
        sleep 1
    done
    return 1
}
send() {
    local method=$1 url=$2 body=${3:-}
    curl -fsS -o /dev/null -X "$method" -H "Authorization: Bearer $token" -H 'Content-Type: application/json' ${body:+-d "$body"} "$url"
}
order() {
    echo '{"processId":"smoke-delivery","parties":[{"partySnapshot":{"partyId":"52409130-f7d0-4a67-8aa0-04b615fff7d7","name":"Smoke Acme","addresses":[{"type":"email","address":{"email":"orders@acme.example"}}],"identifiers":[]},"roles":["ORDERER","RECEIVER"]}],"lines":[{"id":"'"$1"'","productId":"pen","quantity":{"amount":"500","unit":{"symbol":"pcs","name":"pieces"}},"specification":{"colour":"blue"},"parties":[],"pricing":{"type":"CalculatedPricing","unitPrice":{"amount":"2.50","currencyCode":"PLN"},"totalPrice":{"amount":"1250","currencyCode":"PLN"},"breakdownItems":[],"pricedAt":"2026-12-15T09:00:00+00:00"}},{"id":"'"$2"'","productId":"pencil","quantity":{"amount":"100","unit":{"symbol":"pcs","name":"pieces"}},"specification":{},"parties":[],"pricing":{"type":"NotPricedYet"}}]}'
}
# the next public event of Ordering the fulfiller's queue holds, as `<routing key> <payload>`, at most half a minute
next_event() {
    local message
    for _ in $(seq 30); do
        message=$(curl -fsS -u archim:archim -X POST -H 'Content-Type: application/json' \
            -d '{"count":1,"ackmode":"ack_requeue_false","encoding":"auto"}' "$broker/queues/%2f/$queue/get")
        if [ "$message" != "[]" ]; then
            echo "$(field routing_key <<<"$message") $message"
            return 0
        fi
        sleep 1
    done
    return 1
}
expect_event() {
    local name=$1 order=$2 event
    event=$(next_event) || fail "no $name reached the fulfiller"
    [ "${event%% *}" = "$name" ] || fail "the fulfiller got ${event%% *}, not $name"
    grep -q "$order" <<<"$event" || fail "$name is not of the order $order"
}
# the fulfiller's progress, as a module of another deployment sends it with DistributedBus::sendCommand to the service
# `ordering` (the command's schema: ordering-contract, schema/distributed/ordering.update_fulfillment_state.json)
report() {
    local order=$1 status=$2 issues=${3:-[]} payload body
    payload='{"orderId":"'"$order"'","status":"'"$status"'","issues":'"$issues"'}'
    body=$(jq -cn --arg payload "$payload" '{
        routing_key: "ordering",
        payload: $payload,
        payload_encoding: "string",
        properties: {content_type: "application/json", headers: {
            contentType: "application/json",
            "ecotone.distributed.payloadType": "command",
            "ecotone.distributed.routingKey": "ordering.update_fulfillment_state",
            "ecotone.distributed.targetServiceName": "ordering",
            "ecotone.distributed.sourceServiceName": "smoke_fulfiller"
        }}
    }')
    curl -fsS -u archim:archim -X POST -H 'Content-Type: application/json' -d "$body" \
        "$broker/exchanges/%2f/ecotone.distributed/publish" | grep -q '"routed":true' ||
        fail "the report $status of the order $order was routed to no queue"
}

step "the modules' databases"
# a PostgreSQL volume made before a module had its database (docker/postgres/init runs on an empty volume only)
compose up -d --wait postgres >/dev/null || fail "PostgreSQL did not start"
for database in archim_ordering archim_access; do
    compose exec -T postgres psql -U archim -d archim -tAc "SELECT 1 FROM pg_database WHERE datname = '$database'" | grep -q 1 ||
        compose exec -T postgres psql -U archim -d archim -c "CREATE DATABASE $database OWNER archim" >/dev/null
done

step "Access, deployed first"
compose up -d --build --wait "${access[@]}" || fail "Access did not start"
# Keycloak as the processes reach it, inside the network; whichever address a token is asked for at, it names the
# issuer the modules trust; the realm's test client issues it for every module's audience
token=$(compose exec -T access-api curl -fsS -d grant_type=password -d client_id=archim-test -d username=anna@example.com \
    -d password=anna-password http://keycloak:8080/realms/archim/protocol/openid-connect/token | field access_token)
[ -n "$token" ] || fail "Keycloak issued no access token"

step "Ordering built and started"
# a run after an earlier one: its processes stopped, and its queue gone, so that nothing reaches it until it starts
compose rm -sf ordering-api "${consumers[@]}" >/dev/null 2>&1 || true
curl -sS -o /dev/null -u archim:archim -X DELETE "$broker/queues/%2f/distributed_ordering" || true
compose up -d --build --wait ordering-api "${consumers[@]}" || fail "Ordering's processes did not start"

step "the migrations and the deploy step ran to the end, and run again"
[ "$(compose ps -a ordering-migrate --format '{{.ExitCode}}')" = 0 ] || fail "the migrations or the deploy step failed"
compose run --rm --no-deps ordering-migrate >/dev/null || fail "the migrations or the deploy step failed on a deployed database"
status=$(compose run --rm --no-deps ordering-migrate bin/console ecotone:migration:database:setup) ||
    fail "the status of Ecotone's tables cannot be read"
grep -q '| Yes ' <<<"$status" || fail "no table of Ecotone reported"
! grep -q '| No ' <<<"$status" || fail "the migrations left Ecotone's tables uncreated"

step "/health and /ready"
curl -fsS "$api/health" | grep -q '"status":"up"' || fail "/health"
curl -fsS "$api/ready" | grep -q '"status":"ready"' || fail "/ready"

step "no access token, nothing"
headers=$(curl -sS -D - -o /dev/null "$api/ordering/v1/orders" | tr -d '\r')
grep -q '^HTTP/[0-9.]* 401' <<<"$headers" || fail "a request without a token was not refused with 401"
grep -qi '^www-authenticate: Bearer' <<<"$headers" || fail "no Bearer challenge"

step "the first administrator of Access is let in once Access and Ordering told each other"
compose run --rm --no-deps access-migrate bin/console archim:republish ordering "${access_events[@]}" >/dev/null ||
    fail "Access's history cannot be re-published to Ordering"
status=$(answers 200 "$api/ordering/v1/orders") || fail "GET …/orders answered $status to the first administrator, not 200"

step "the fulfiller's queue, following Ordering's public events over the Distributed Bus"
curl -fsS -u archim:archim -X PUT -H 'Content-Type: application/json' -d '{"durable":true}' "$broker/queues/%2f/$queue" >/dev/null
curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue/contents" >/dev/null
curl -fsS -u archim:archim -X POST -H 'Content-Type: application/json' -d '{"routing_key":"public.ordering.#"}' "$broker/bindings/%2f/e/ecotone.distributed/q/$queue" >/dev/null
trap 'curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue" >/dev/null || true' EXIT

step "an order placed and confirmed reaches its fulfiller through the broker"
fulfilled=$(uuid) pens=$(uuid) pencils=$(uuid)
status=$(curl -sS -o /dev/null -w '%{http_code}' -X PUT -H "Authorization: Bearer $token" -H 'Content-Type: application/json' \
    -d "$(order "$pens" "$pencils")" "$api/ordering/v1/orders/$fulfilled")
[ "$status" = 201 ] || fail "placing the order answered $status, not 201"
send PUT "$api/ordering/v1/orders/$fulfilled/confirmation" || fail "the order was not confirmed"
expect_event public.ordering.order_confirmed "$fulfilled"

step "a line removed from the confirmed order, with a reason, reaches its fulfiller"
send DELETE "$api/ordering/v1/orders/$fulfilled/lines/$pencils?reason=Out+of+stock" || fail "the line was not removed"
expect_event public.ordering.order_line_removed "$pencils"

step "the fulfiller's progress over the broker moves the order to processing, then fulfilled"
report "$fulfilled" in-progress '[{"code":"courier-late","severity":"warning","foundAt":"2026-12-15T10:00:00+00:00","context":{"minutes":30}}]'
tells '"status":"processing"' "$api/ordering/v1/orders/$fulfilled" || fail "the progress did not reach the order"
tells '"code":"courier-late"' "$api/ordering/v1/orders/$fulfilled" || fail "the issue of the progress is not read with the order"
report "$fulfilled" completed
tells '"status":"fulfilled"' "$api/ordering/v1/orders/$fulfilled" || fail "the order was not fulfilled"
tells '"status":"fulfilled"' "$api/ordering/v1/orders?process=smoke-delivery&status=fulfilled" || fail "the fulfilled order is not found"

step "a failed fulfillment cancels another order with the fulfiller's issues"
failed=$(uuid)
send PUT "$api/ordering/v1/orders/$failed" "$(order "$(uuid)" "$(uuid)")" || fail "the other order was not placed"
send PUT "$api/ordering/v1/orders/$failed/confirmation" || fail "the other order was not confirmed"
expect_event public.ordering.order_confirmed "$failed"
report "$failed" failed '[{"code":"address-unknown","severity":"error","foundAt":"2026-12-15T11:00:00+00:00","context":{}}]'
tells '"status":"cancelled".*"code":"address-unknown"' "$api/ordering/v1/orders/$failed" ||
    fail "the failure did not cancel the order with its issue"

step "an order cancelled once its fulfillment started reaches its fulfiller"
cancelled=$(uuid)
send PUT "$api/ordering/v1/orders/$cancelled" "$(order "$(uuid)" "$(uuid)")" || fail "the third order was not placed"
send PUT "$api/ordering/v1/orders/$cancelled/confirmation" || fail "the third order was not confirmed"
expect_event public.ordering.order_confirmed "$cancelled"
send PUT "$api/ordering/v1/orders/$cancelled/cancellation" || fail "the third order was not cancelled"
expect_event public.ordering.order_cancelled "$cancelled"

step "every consumer is running"
for consumer in "${consumers[@]}"; do
    [ "$(compose ps "$consumer" --format '{{.State}}')" = running ] || fail "$consumer is not running"
done

echo "OK"
