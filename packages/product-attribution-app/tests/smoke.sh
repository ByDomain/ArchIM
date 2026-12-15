#!/usr/bin/env bash
# Smoke test of Product attribution's image (ADR 0024): from the root of the repository, with Docker Compose,
#   packages/product-attribution-app/tests/smoke.sh
# starts Access, Party and Product, then, as a module deployed after them, builds the image and starts Product
# attribution's processes next to them (compose.yaml, profile `apps`), each module in its own deployment, telling the
# others only through the broker. Checks that:
# - the migrations and the deploy step ran to the end (twice: a later deployment runs them again) and created
#   Ecotone's tables;
# - the API answers /health and /ready, and refuses a request without an access token;
# - with Access's history re-published to Product attribution and its catalogue forwarded to Access, the first
#   administrator of Access (anna@example.com of the realm) is let in with a token Keycloak issued;
# - a party and a product (with a component) made before Product attribution was deployed are unknown to it until
#   Party and Product re-published their histories to it, and then linked, the composition known as well;
# - a party and a product made once it runs reach it through the broker, and are linked;
# - the public event of a link reaches the broker through the outbox;
# - every consumer is still running.
# Leaves the processes running; `docker compose --profile apps down` stops them.
set -euo pipefail

api="http://localhost:${ARCHIM_PRODUCT_ATTRIBUTION_PORT:-55084}"
party_api="http://localhost:${ARCHIM_PARTY_PORT:-55081}"
product_api="http://localhost:${ARCHIM_PRODUCT_PORT:-55083}"
broker="http://localhost:${ARCHIM_AMQP_UI_PORT:-55673}/api"
consumers=(product-attribution-commands product-attribution-party-events product-attribution-product-events
    product-attribution-public-events product-attribution-republication product-attribution-access-events
    product-attribution-catalogues)
access=(access-api access-commands access-party-events access-provider-directory access-public-events access-republication)
party=(party-api party-commands party-public-events party-republication party-replies-outbox party-replies party-access-events party-catalogues)
product=(product-api product-commands product-housekeeping product-public-events product-republication product-access-events product-catalogues)
queue=smoke_product_attribution_public_events
access_events=(public.access.account_registered public.access.account_activated public.access.account_suspended
    public.access.account_linked_to_party public.access.role_defined public.access.role_permissions_changed
    public.access.role_removed public.access.role_granted public.access.role_revoked)

compose() { docker compose --profile apps "$@"; }
fail() {
    echo "FAILED: $*" >&2
    compose ps -a >&2
    compose logs --no-color --tail 50 product-attribution-migrate product-attribution-api "${consumers[@]}" >&2
    exit 1
}
step() { echo "- $*"; }
field() { sed -n "s/.*\"$1\":\"\([^\"]*\)\".*/\1/p"; }
uuid() { cat /proc/sys/kernel/random/uuid; }
# Access's history re-published to a module deployed after it (ADR 0010)
access_history_to() {
    compose run --rm --no-deps access-migrate bin/console archim:republish "$1" "${access_events[@]}" >/dev/null ||
        fail "Access's history cannot be re-published to $1"
}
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
register() {
    curl -fsS -o /dev/null -X PUT -H "Authorization: Bearer $token" -H 'Content-Type: application/json' \
        -d '{"kind":"organization","name":"Smoke '"$1"'"}' "$party_api/party/v1/parties/$1" || fail "the party $1 was not registered"
}
publish() {
    curl -fsS -o /dev/null -X PUT -H "Authorization: Bearer $token" -H 'Content-Type: application/json' \
        -d '{"kind":"PRODUCT_TYPE","id":{"type":"UUID","value":"'"$1"'"},"name":"Smoke '"$1"'","description":"A product of the smoke test","metadata":[],"applicability":{"type":"alwaysTrue"},"trackingStrategy":"IDENTICAL","preferredUnit":{"symbol":"pcs","name":"pieces"},"features":[]}' \
        "$product_api/product/v1/definitions/$1/draft" || fail "the draft of $1 was not defined"
    curl -fsS -o /dev/null -X POST -H "Authorization: Bearer $token" -H 'Content-Type: application/json' \
        -d '{"validFrom":"2026-01-01T00:00:00+00:00"}' "$product_api/product/v1/definitions/$1/versions" || fail "$1 was not published"
}
link() { echo '{"product":{"type":"UUID","value":"'"$1"'"},"role":"manufacturer","party":"'"$2"'"}'; }

step "the modules' databases"
# a PostgreSQL volume made before a module had its database (docker/postgres/init runs on an empty volume only)
compose up -d --wait postgres >/dev/null || fail "PostgreSQL did not start"
for database in archim_product_attribution archim_party archim_product archim_access; do
    compose exec -T postgres psql -U archim -d archim -tAc "SELECT 1 FROM pg_database WHERE datname = '$database'" | grep -q 1 ||
        compose exec -T postgres psql -U archim -d archim -c "CREATE DATABASE $database OWNER archim" >/dev/null
done

step "Access, Party and Product, deployed first"
compose up -d --build --wait "${access[@]}" "${party[@]}" "${product[@]}" || fail "Access, Party or Product did not start"
access_history_to party
access_history_to product
# Keycloak as the processes reach it, inside the network; whichever address a token is asked for at, it names the
# issuer the modules trust; the realm's test client issues it for every module's audience
token=$(compose exec -T party-api curl -fsS -d grant_type=password -d client_id=archim-test -d username=anna@example.com \
    -d password=anna-password http://keycloak:8080/realms/archim/protocol/openid-connect/token | field access_token)
[ -n "$token" ] || fail "Keycloak issued no access token"
status=$(answers 200 "$party_api/party/v1/parties?name=Smoke") || fail "Party answered $status to the first administrator, not 200"
status=$(answers 200 "$product_api/product/v1/definitions") || fail "Product answered $status to the first administrator, not 200"

step "Product attribution not deployed yet"
# a run after an earlier one: its processes stopped, and its queue gone, so that nothing reaches it until it starts
compose rm -sf product-attribution-api "${consumers[@]}" >/dev/null 2>&1 || true
curl -sS -o /dev/null -u archim:archim -X DELETE "$broker/queues/%2f/distributed_product_attribution" || true

step "a party and a product made before Product attribution is deployed"
earlier_party=$(uuid)
earlier_product=$(uuid)
earlier_component=$(uuid)
register "$earlier_party"
publish "$earlier_product"
publish "$earlier_component"
curl -fsS -o /dev/null -X PUT -H "Authorization: Bearer $token" -H 'Content-Type: application/json' \
    -d '{"from":{"type":"UUID","value":"'"$earlier_product"'"},"type":"CONSISTS_OF","to":{"type":"UUID","value":"'"$earlier_component"'"},"quantity":{"amount":"1","unit":{"symbol":"pcs","name":"pieces"}}}' \
    "$product_api/product/v1/relationships/$(uuid)" || fail "the composition was not added"

step "Product attribution built and started"
compose up -d --build --wait product-attribution-api "${consumers[@]}" || fail "Product attribution's processes did not start"

step "the migrations and the deploy step ran to the end, and run again"
[ "$(compose ps -a product-attribution-migrate --format '{{.ExitCode}}')" = 0 ] || fail "the migrations or the deploy step failed"
compose run --rm --no-deps product-attribution-migrate >/dev/null ||
    fail "the migrations or the deploy step failed on a deployed database"
status=$(compose run --rm --no-deps product-attribution-migrate bin/console ecotone:migration:database:setup) ||
    fail "the status of Ecotone's tables cannot be read"
grep -q '| Yes ' <<<"$status" || fail "no table of Ecotone reported"
! grep -q '| No ' <<<"$status" || fail "the migrations left Ecotone's tables uncreated"

step "/health and /ready"
curl -fsS "$api/health" | grep -q '"status":"up"' || fail "/health"
curl -fsS "$api/ready" | grep -q '"status":"ready"' || fail "/ready"

step "no access token, nothing"
headers=$(curl -sS -D - -o /dev/null "$api/product-attribution/v1/parties/$earlier_party/products" | tr -d '\r')
grep -q '^HTTP/[0-9.]* 401' <<<"$headers" || fail "a request without a token was not refused with 401"
grep -qi '^www-authenticate: Bearer' <<<"$headers" || fail "no Bearer challenge"

step "the first administrator of Access is let in once Access and Product attribution told each other"
access_history_to product_attribution
status=$(answers 200 "$api/product-attribution/v1/parties/$earlier_party/products") ||
    fail "GET …/parties/{partyId}/products answered $status to the first administrator, not 200"

step "a queue following the Distributed Bus"
curl -fsS -u archim:archim -X PUT -H 'Content-Type: application/json' -d '{"durable":true}' "$broker/queues/%2f/$queue" >/dev/null
curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue/contents" >/dev/null
curl -fsS -u archim:archim -X POST -H 'Content-Type: application/json' -d '{"routing_key":"public.product_attribution.#"}' "$broker/bindings/%2f/e/ecotone.distributed/q/$queue" >/dev/null
trap 'curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue" >/dev/null || true' EXIT

step "what Party and Product published before, unknown until they re-publish it"
earlier_link=$(uuid)
status=$(curl -sS -o /dev/null -w '%{http_code}' -X PUT -H "Authorization: Bearer $token" -H 'Content-Type: application/json' \
    -d "$(link "$earlier_product" "$earlier_party")" "$api/product-attribution/v1/links/$earlier_link")
[ "$status" = 422 ] || fail "a link of a product published before the deployment answered $status, not 422"
compose run --rm --no-deps party-migrate bin/console archim:republish product_attribution \
    public.party.person_registered public.party.organization_registered >/dev/null ||
    fail "Party's history cannot be re-published to Product attribution"
compose run --rm --no-deps product-migrate bin/console archim:republish product_attribution \
    public.product.product_type_version_published public.product.package_type_version_published \
    public.product.product_type_withdrawn public.product.package_type_withdrawn \
    public.product.product_relationship_added public.product.product_relationship_invalidated >/dev/null ||
    fail "Product's history cannot be re-published to Product attribution"
status=$(answers 201 -X PUT -d "$(link "$earlier_product" "$earlier_party")" "$api/product-attribution/v1/links/$earlier_link") ||
    fail "the link of what Party and Product re-published answered $status, not 201"
# the composition, re-published as well: the party behind the component is behind the product's components
status=$(answers 201 -X PUT -d "$(link "$earlier_component" "$earlier_party")" "$api/product-attribution/v1/links/$(uuid)") ||
    fail "the link of the component answered $status, not 201"
curl -fsS -H "Authorization: Bearer $token" "$api/product-attribution/v1/products/$earlier_product/components/parties" |
    grep -q "$earlier_party" || fail "the parties behind the product's components do not name the component's party"

step "what Party and Product publish once it runs, through the broker"
later_party=$(uuid)
later_product=$(uuid)
register "$later_party"
publish "$later_product"
status=$(answers 201 -X PUT -d "$(link "$later_product" "$later_party")" "$api/product-attribution/v1/links/$(uuid)") ||
    fail "the link of what Party and Product published since answered $status, not 201"
curl -fsS -H "Authorization: Bearer $token" "$api/product-attribution/v1/parties/$later_party/products" | grep -q "$later_product" ||
    fail "the products of the party do not name the linked product"

step "the public event of a link reaches the broker"
for _ in $(seq 30); do
    # the broker's statistics come a few seconds late: no count yet reads as none
    messages=$(curl -fsS -u archim:archim "$broker/queues/%2f/$queue" | grep -o '"messages":[0-9]*' | head -1 | cut -d: -f2 || true)
    [ "${messages:-0}" -gt 0 ] && break
    sleep 1
done
[ "${messages:-0}" -gt 0 ] || fail "no public event of a link reached the broker"

step "every consumer is running"
for consumer in "${consumers[@]}"; do
    [ "$(compose ps "$consumer" --format '{{.State}}')" = running ] || fail "$consumer is not running"
done

echo "OK"
