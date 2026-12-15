#!/usr/bin/env bash
# Smoke test of Catalog's image (ADR 0024): from the root of the repository, with Docker Compose,
#   packages/catalog-app/tests/smoke.sh
# starts Access, Party, Product and Product attribution, then, as a module deployed after them, builds the image and
# starts Catalog's processes next to them (compose.yaml, profile `apps`), each module in its own deployment, telling
# the others only through the broker. Checks that:
# - the migrations and the deploy step ran to the end (twice: a later deployment runs them again) and created
#   Ecotone's tables;
# - the API answers /health and /ready, and refuses a request without an access token;
# - with Access's history re-published to Catalog and its catalogue forwarded to Access, the first administrator of
#   Access (anna@example.com of the realm) is let in with a token Keycloak issued;
# - a product made before Catalog was deployed is unknown to it until Product re-published its history to it; with
#   Party's, Product's and Product attribution's histories re-published, every public event of theirs Catalog listens
#   to, the product's entry is drafted and published, its related offer and its manufacturer, named, are told;
# - what they publish once it runs reaches it through the broker: a product published since, a manufacturer renamed,
#   a link and a relationship ended, a definition withdrawn, which withdraws its entry;
# - the public event of an entry reaches the broker through the outbox;
# - every consumer is still running.
# Leaves the processes running; `docker compose --profile apps down` stops them.
set -euo pipefail

api="http://localhost:${ARCHIM_CATALOG_PORT:-55085}"
party_api="http://localhost:${ARCHIM_PARTY_PORT:-55081}"
product_api="http://localhost:${ARCHIM_PRODUCT_PORT:-55083}"
attribution_api="http://localhost:${ARCHIM_PRODUCT_ATTRIBUTION_PORT:-55084}"
broker="http://localhost:${ARCHIM_AMQP_UI_PORT:-55673}/api"
consumers=(catalog-commands catalog-product-events catalog-product-attribution-events catalog-party-events
    catalog-housekeeping catalog-public-events catalog-republication catalog-access-events catalog-catalogues)
access=(access-api access-commands access-party-events access-provider-directory access-public-events access-republication)
party=(party-api party-commands party-public-events party-republication party-replies-outbox party-replies party-access-events party-catalogues)
product=(product-api product-commands product-housekeeping product-public-events product-republication product-access-events product-catalogues)
attribution=(product-attribution-api product-attribution-commands product-attribution-party-events
    product-attribution-product-events product-attribution-public-events product-attribution-republication
    product-attribution-access-events product-attribution-catalogues)
queue=smoke_catalog_public_events
access_events=(public.access.account_registered public.access.account_activated public.access.account_suspended
    public.access.account_linked_to_party public.access.role_defined public.access.role_permissions_changed
    public.access.role_removed public.access.role_granted public.access.role_revoked)

compose() { docker compose --profile apps "$@"; }
fail() {
    echo "FAILED: $*" >&2
    compose ps -a >&2
    compose logs --no-color --tail 50 catalog-migrate catalog-api "${consumers[@]}" >&2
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
    local method=$1 url=$2 body=$3
    curl -fsS -o /dev/null -X "$method" -H "Authorization: Bearer $token" -H 'Content-Type: application/json' -d "$body" "$url"
}
register() {
    send PUT "$party_api/party/v1/parties/$1" '{"kind":"organization","name":"Smoke '"$1"'"}' || fail "the party $1 was not registered"
}
publish() {
    send PUT "$product_api/product/v1/definitions/$1/draft" \
        '{"kind":"PRODUCT_TYPE","id":{"type":"UUID","value":"'"$1"'"},"name":"Smoke '"$1"'","description":"A product of the smoke test","metadata":[],"applicability":{"type":"alwaysTrue"},"trackingStrategy":"IDENTICAL","preferredUnit":{"symbol":"pcs","name":"pieces"},"features":[]}' ||
        fail "the draft of $1 was not defined"
    send POST "$product_api/product/v1/definitions/$1/versions" '{"validFrom":"2026-01-01T00:00:00+00:00"}' || fail "$1 was not published"
}
relate() {
    send PUT "$product_api/product/v1/relationships/$1" \
        '{"from":{"type":"UUID","value":"'"$2"'"},"type":"COMPLEMENTED_BY","to":{"type":"UUID","value":"'"$3"'"}}' ||
        fail "the relationship $1 was not added"
}
entry() { echo '{"product":"'"$1"'","texts":[{"locale":"pl-PL","name":"Smoke '"$1"'"}],"channels":["web"]}'; }
# drafted once Catalog knows the product, and published
offered() {
    status=$(answers 201 -X PUT -d "$(entry "$2")" "$api/catalog/v1/entries/$1") ||
        fail "the entry of $2 answered $status, not 201"
    send PUT "$api/catalog/v1/entries/$1/publication" '{}' || fail "the entry $1 was not published"
}

step "the modules' databases"
# a PostgreSQL volume made before a module had its database (docker/postgres/init runs on an empty volume only)
compose up -d --wait postgres >/dev/null || fail "PostgreSQL did not start"
for database in archim_catalog archim_product_attribution archim_party archim_product archim_access; do
    compose exec -T postgres psql -U archim -d archim -tAc "SELECT 1 FROM pg_database WHERE datname = '$database'" | grep -q 1 ||
        compose exec -T postgres psql -U archim -d archim -c "CREATE DATABASE $database OWNER archim" >/dev/null
done

step "Access, Party, Product and Product attribution, deployed first"
compose up -d --build --wait "${access[@]}" "${party[@]}" "${product[@]}" "${attribution[@]}" ||
    fail "Access, Party, Product or Product attribution did not start"
access_history_to party
access_history_to product
access_history_to product_attribution
# Keycloak as the processes reach it, inside the network; whichever address a token is asked for at, it names the
# issuer the modules trust; the realm's test client issues it for every module's audience
token=$(compose exec -T party-api curl -fsS -d grant_type=password -d client_id=archim-test -d username=anna@example.com \
    -d password=anna-password http://keycloak:8080/realms/archim/protocol/openid-connect/token | field access_token)
[ -n "$token" ] || fail "Keycloak issued no access token"
status=$(answers 200 "$party_api/party/v1/parties?name=Smoke") || fail "Party answered $status to the first administrator, not 200"
status=$(answers 200 "$product_api/product/v1/definitions") || fail "Product answered $status to the first administrator, not 200"
status=$(answers 200 "$attribution_api/product-attribution/v1/parties/$(uuid)/products") ||
    fail "Product attribution answered $status to the first administrator, not 200"

step "Catalog not deployed yet"
# a run after an earlier one: its processes stopped, and its queue gone, so that nothing reaches it until it starts
compose rm -sf catalog-api "${consumers[@]}" >/dev/null 2>&1 || true
curl -sS -o /dev/null -u archim:archim -X DELETE "$broker/queues/%2f/distributed_catalog" || true

step "a manufacturer, a product and its complement made before Catalog is deployed"
earlier_party=$(uuid)
earlier_product=$(uuid)
earlier_complement=$(uuid)
earlier_relationship=$(uuid)
earlier_link=$(uuid)
register "$earlier_party"
publish "$earlier_product"
publish "$earlier_complement"
relate "$earlier_relationship" "$earlier_product" "$earlier_complement"
# Product attribution knows the party and the product once their events reached it through the broker
status=$(answers 201 -X PUT -d '{"product":{"type":"UUID","value":"'"$earlier_product"'"},"role":"manufacturer","party":"'"$earlier_party"'"}' \
    "$attribution_api/product-attribution/v1/links/$earlier_link") || fail "the manufacturer's link answered $status, not 201"

step "Catalog built and started"
compose up -d --build --wait catalog-api "${consumers[@]}" || fail "Catalog's processes did not start"

step "the migrations and the deploy step ran to the end, and run again"
[ "$(compose ps -a catalog-migrate --format '{{.ExitCode}}')" = 0 ] || fail "the migrations or the deploy step failed"
compose run --rm --no-deps catalog-migrate >/dev/null || fail "the migrations or the deploy step failed on a deployed database"
status=$(compose run --rm --no-deps catalog-migrate bin/console ecotone:migration:database:setup) ||
    fail "the status of Ecotone's tables cannot be read"
grep -q '| Yes ' <<<"$status" || fail "no table of Ecotone reported"
! grep -q '| No ' <<<"$status" || fail "the migrations left Ecotone's tables uncreated"

step "/health and /ready"
curl -fsS "$api/health" | grep -q '"status":"up"' || fail "/health"
curl -fsS "$api/ready" | grep -q '"status":"ready"' || fail "/ready"

step "no access token, nothing"
headers=$(curl -sS -D - -o /dev/null "$api/catalog/v1/offer?channel=web&locale=pl-PL" | tr -d '\r')
grep -q '^HTTP/[0-9.]* 401' <<<"$headers" || fail "a request without a token was not refused with 401"
grep -qi '^www-authenticate: Bearer' <<<"$headers" || fail "no Bearer challenge"

step "the first administrator of Access is let in once Access and Catalog told each other"
access_history_to catalog
status=$(answers 200 "$api/catalog/v1/offer?channel=web&locale=pl-PL") ||
    fail "GET …/offer answered $status to the first administrator, not 200"

step "a queue following the Distributed Bus"
curl -fsS -u archim:archim -X PUT -H 'Content-Type: application/json' -d '{"durable":true}' "$broker/queues/%2f/$queue" >/dev/null
curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue/contents" >/dev/null
curl -fsS -u archim:archim -X POST -H 'Content-Type: application/json' -d '{"routing_key":"public.catalog.#"}' "$broker/bindings/%2f/e/ecotone.distributed/q/$queue" >/dev/null
trap 'curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue" >/dev/null || true' EXIT

step "what Party, Product and Product attribution published before, unknown until they re-publish it"
earlier_entry=$(uuid)
status=$(curl -sS -o /dev/null -w '%{http_code}' -X PUT -H "Authorization: Bearer $token" -H 'Content-Type: application/json' \
    -d "$(entry "$earlier_product")" "$api/catalog/v1/entries/$earlier_entry")
[ "$status" = 422 ] || fail "an entry of a product published before the deployment answered $status, not 422"
compose run --rm --no-deps party-migrate bin/console archim:republish catalog \
    public.party.person_registered public.party.personal_data_updated public.party.personal_data_erased \
    public.party.organization_registered public.party.organization_name_changed >/dev/null ||
    fail "Party's history cannot be re-published to Catalog"
compose run --rm --no-deps product-migrate bin/console archim:republish catalog \
    public.product.product_type_version_published public.product.package_type_version_published \
    public.product.product_type_withdrawn public.product.package_type_withdrawn \
    public.product.product_relationship_added public.product.product_relationship_invalidated >/dev/null ||
    fail "Product's history cannot be re-published to Catalog"
compose run --rm --no-deps product-attribution-migrate bin/console archim:republish catalog \
    public.product_attribution.product_party_link_added public.product_attribution.product_party_link_invalidated >/dev/null ||
    fail "Product attribution's history cannot be re-published to Catalog"
offered "$earlier_entry" "$earlier_product"
offered "$(uuid)" "$earlier_complement"
related="$api/catalog/v1/products/$earlier_product/related-offers?channel=web&locale=pl-PL"
parties="$api/catalog/v1/products/$earlier_product/parties"
tells "\"type\":\"COMPLEMENTED_BY\".*\"product\":\"$earlier_complement\"" "$related" ||
    fail "the related offers of the product do not name its complement"
tells "\"party\":\"$earlier_party\",\"name\":\"Smoke $earlier_party\"" "$parties" ||
    fail "the parties of the product do not name its manufacturer"

step "the public event of an entry reaches the broker"
for _ in $(seq 30); do
    # the broker's statistics come a few seconds late: no count yet reads as none
    messages=$(curl -fsS -u archim:archim "$broker/queues/%2f/$queue" | grep -o '"messages":[0-9]*' | head -1 | cut -d: -f2 || true)
    [ "${messages:-0}" -gt 0 ] && break
    sleep 1
done
[ "${messages:-0}" -gt 0 ] || fail "no public event of an entry reached the broker"

step "what Party, Product and Product attribution publish once it runs, through the broker"
later_product=$(uuid)
publish "$later_product"
offered "$(uuid)" "$later_product"
send PUT "$party_api/party/v1/parties/$earlier_party/names/general" '{"name":"Smoke renamed"}' || fail "the party was not renamed"
tells "\"party\":\"$earlier_party\",\"name\":\"Smoke renamed\"" "$parties" || fail "the manufacturer's new name did not reach Catalog"
send PUT "$attribution_api/product-attribution/v1/links/$earlier_link/end" '{"validTo":"2026-06-30T23:59:59+00:00"}' ||
    fail "the link was not ended"
tells '^\{"parties":\[\]\}$' "$parties" || fail "the end of the link did not reach Catalog"
send PUT "$product_api/product/v1/relationships/$earlier_relationship/end" '{"validTo":"2026-06-30T23:59:59+00:00"}' ||
    fail "the relationship was not ended"
tells '^\{"relatedOffers":\[\]\}$' "$related" || fail "the end of the relationship did not reach Catalog"
send PUT "$product_api/product/v1/definitions/$earlier_product/withdrawal" '{"withdrawnFrom":"2026-07-01T00:00:00+00:00"}' ||
    fail "the product was not withdrawn"
tells '"withdrawalReason":"product-withdrawn"' "$api/catalog/v1/entries/$earlier_entry" ||
    fail "the withdrawal of the product did not withdraw its entry"

step "every consumer is running"
for consumer in "${consumers[@]}"; do
    [ "$(compose ps "$consumer" --format '{{.State}}')" = running ] || fail "$consumer is not running"
done

echo "OK"
