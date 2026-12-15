#!/usr/bin/env bash
# Smoke test of CRM's image (ADR 0024): from the root of the repository, with Docker Compose,
#   packages/crm-app/tests/smoke.sh
# starts Access and Party, then, as a module deployed after them, builds the image and starts CRM's processes next to
# them (compose.yaml, profile `apps`), each module in its own deployment, telling the others only through the broker.
# CRM's image ships no pipeline, the customer's part: its processes run on the smoke test's image, CRM's with a
# pipeline (tests/smoke/).
# Checks that:
# - the migrations and the deploy step ran to the end (twice: a later deployment runs them again) and created
#   Ecotone's tables;
# - the API answers /health and /ready, and refuses a request without an access token;
# - with Access's history re-published to CRM and its catalogue forwarded to Access, the first administrator of Access
#   (anna@example.com of the realm) is let in with a token Keycloak issued;
# - an organization registered before CRM was deployed is unknown to it until Party re-published its history to it;
#   then an opportunity with it opens, in a stage of the smoke test's pipeline;
# - a lead qualified and converted is registered in Party as a person, through the broker, with CRM's command and
#   Party's answer; its opportunity won makes the person a client in Party;
# - Party's erasure of the person reaches CRM: the opportunity's title, personal data, is forgotten;
# - the public events of CRM reach the broker through the outbox;
# - every consumer is still running.
# Leaves the processes running; `docker compose --profile apps down` stops them.
set -euo pipefail

api="http://localhost:${ARCHIM_CRM_PORT:-55086}"
party_api="http://localhost:${ARCHIM_PARTY_PORT:-55081}"
broker="http://localhost:${ARCHIM_AMQP_UI_PORT:-55673}/api"
consumers=(crm-commands crm-party-events crm-party-commands crm-public-events crm-republication crm-access-events
    crm-catalogues)
access=(access-api access-commands access-party-events access-provider-directory access-public-events access-republication)
party=(party-api party-commands party-public-events party-republication party-replies-outbox party-replies party-access-events party-catalogues)
queue=smoke_crm_public_events
access_events=(public.access.account_registered public.access.account_activated public.access.account_suspended
    public.access.account_linked_to_party public.access.role_defined public.access.role_permissions_changed
    public.access.role_removed public.access.role_granted public.access.role_revoked)

compose() { docker compose -f compose.yaml -f packages/crm-app/tests/smoke/compose.yaml --profile apps "$@"; }
fail() {
    echo "FAILED: $*" >&2
    compose ps -a >&2
    compose logs --no-color --tail 50 crm-migrate crm-api "${consumers[@]}" >&2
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
opportunity() {
    echo '{"party":"'"$1"'","title":"'"$2"'","stage":"proposal","plan":{"expectedValue":{"amount":"1200.50","currencyCode":"PLN"},"expectedCloseOn":"2027-03-31","nextStep":{"description":"Call back","dueOn":"2027-01-15"}}}'
}

step "the modules' databases"
# a PostgreSQL volume made before a module had its database (docker/postgres/init runs on an empty volume only)
compose up -d --wait postgres >/dev/null || fail "PostgreSQL did not start"
for database in archim_crm archim_party archim_access; do
    compose exec -T postgres psql -U archim -d archim -tAc "SELECT 1 FROM pg_database WHERE datname = '$database'" | grep -q 1 ||
        compose exec -T postgres psql -U archim -d archim -c "CREATE DATABASE $database OWNER archim" >/dev/null
done

step "Access and Party, deployed first"
compose up -d --build --wait "${access[@]}" "${party[@]}" || fail "Access or Party did not start"
access_history_to party
# Keycloak as the processes reach it, inside the network; whichever address a token is asked for at, it names the
# issuer the modules trust; the realm's test client issues it for every module's audience
token=$(compose exec -T party-api curl -fsS -d grant_type=password -d client_id=archim-test -d username=anna@example.com \
    -d password=anna-password http://keycloak:8080/realms/archim/protocol/openid-connect/token | field access_token)
[ -n "$token" ] || fail "Keycloak issued no access token"
status=$(answers 200 "$party_api/party/v1/parties?name=Smoke") || fail "Party answered $status to the first administrator, not 200"

step "CRM not deployed yet"
# a run after an earlier one: its processes stopped, and its queue gone, so that nothing reaches it until it starts
compose rm -sf crm-api "${consumers[@]}" >/dev/null 2>&1 || true
curl -sS -o /dev/null -u archim:archim -X DELETE "$broker/queues/%2f/distributed_crm" || true

step "an organization registered before CRM is deployed"
earlier_party=$(uuid)
send PUT "$party_api/party/v1/parties/$earlier_party" '{"kind":"organization","name":"Smoke '"$earlier_party"'"}' ||
    fail "the organization was not registered"

step "CRM built and started"
# CRM's image first: the smoke test's image is built from it
docker compose --profile apps build crm-api >/dev/null || fail "CRM's image was not built"
compose up -d --build --wait crm-api "${consumers[@]}" || fail "CRM's processes did not start"

step "the migrations and the deploy step ran to the end, and run again"
[ "$(compose ps -a crm-migrate --format '{{.ExitCode}}')" = 0 ] || fail "the migrations or the deploy step failed"
compose run --rm --no-deps crm-migrate >/dev/null || fail "the migrations or the deploy step failed on a deployed database"
status=$(compose run --rm --no-deps crm-migrate bin/console ecotone:migration:database:setup) ||
    fail "the status of Ecotone's tables cannot be read"
grep -q '| Yes ' <<<"$status" || fail "no table of Ecotone reported"
! grep -q '| No ' <<<"$status" || fail "the migrations left Ecotone's tables uncreated"

step "/health and /ready"
curl -fsS "$api/health" | grep -q '"status":"up"' || fail "/health"
curl -fsS "$api/ready" | grep -q '"status":"ready"' || fail "/ready"

step "no access token, nothing"
headers=$(curl -sS -D - -o /dev/null "$api/crm/v1/leads" | tr -d '\r')
grep -q '^HTTP/[0-9.]* 401' <<<"$headers" || fail "a request without a token was not refused with 401"
grep -qi '^www-authenticate: Bearer' <<<"$headers" || fail "no Bearer challenge"

step "the first administrator of Access is let in once Access and CRM told each other"
access_history_to crm
status=$(answers 200 "$api/crm/v1/leads") || fail "GET …/leads answered $status to the first administrator, not 200"

step "a queue following the Distributed Bus"
curl -fsS -u archim:archim -X PUT -H 'Content-Type: application/json' -d '{"durable":true}' "$broker/queues/%2f/$queue" >/dev/null
curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue/contents" >/dev/null
curl -fsS -u archim:archim -X POST -H 'Content-Type: application/json' -d '{"routing_key":"public.crm.#"}' "$broker/bindings/%2f/e/ecotone.distributed/q/$queue" >/dev/null
trap 'curl -fsS -u archim:archim -X DELETE "$broker/queues/%2f/$queue" >/dev/null || true' EXIT

step "the organization Party registered before, unknown until Party re-publishes its history"
earlier_opportunity=$(uuid)
status=$(curl -sS -o /dev/null -w '%{http_code}' -X PUT -H "Authorization: Bearer $token" -H 'Content-Type: application/json' \
    -d "$(opportunity "$earlier_party" "Smoke deal")" "$api/crm/v1/opportunities/$earlier_opportunity")
[ "$status" = 422 ] || fail "an opportunity with a party registered before the deployment answered $status, not 422"
compose run --rm --no-deps party-migrate bin/console archim:republish crm \
    public.party.person_registered public.party.organization_registered public.party.personal_data_erased >/dev/null ||
    fail "Party's history cannot be re-published to CRM"
status=$(answers 201 -X PUT -d "$(opportunity "$earlier_party" "Smoke deal")" "$api/crm/v1/opportunities/$earlier_opportunity") ||
    fail "the opportunity with the organization answered $status, not 201"
tells '"stage":"proposal"' "$api/crm/v1/opportunities?party=$earlier_party" || fail "the opportunity is not in the pipeline"

step "the public events of CRM reach the broker"
for _ in $(seq 30); do
    # the broker's statistics come a few seconds late: no count yet reads as none
    messages=$(curl -fsS -u archim:archim "$broker/queues/%2f/$queue" | grep -o '"messages":[0-9]*' | head -1 | cut -d: -f2 || true)
    [ "${messages:-0}" -gt 0 ] && break
    sleep 1
done
[ "${messages:-0}" -gt 0 ] || fail "no public event of CRM reached the broker"

step "a lead converted into a person Party registers, through the broker"
lead=$(uuid)
send PUT "$api/crm/v1/leads/$lead" '{"prospect":{"kind":"person","firstName":"Anna","lastName":"Smoke"}}' ||
    fail "the lead was not captured"
send PUT "$api/crm/v1/leads/$lead/qualification" '{}' || fail "the lead was not qualified"
status=$(curl -sS -o /dev/null -w '%{http_code}' -X POST -H "Authorization: Bearer $token" -H 'Content-Type: application/json' \
    -d '{"opportunity":{"title":"Smoke pens for Anna","stage":"qualification","plan":{"expectedValue":{"amount":"800","currencyCode":"PLN"},"expectedCloseOn":"2027-02-28"}}}' \
    "$api/crm/v1/leads/$lead/conversion")
[ "$status" = 202 ] || fail "the conversion of the lead answered $status, not 202"
tells '"status":"converted"' "$api/crm/v1/leads/$lead" || fail "Party's answer did not convert the lead"
converted=$(curl -fsS -H "Authorization: Bearer $token" "$api/crm/v1/leads/$lead")
person=$(field party <<<"$converted")
lead_opportunity=$(field opportunity <<<"$converted")
tells '"lastName":"Smoke"' "$party_api/party/v1/parties/$person" || fail "the person of the lead is not registered in Party"

step "the opportunity won makes the person a client in Party"
send PUT "$api/crm/v1/opportunities/$lead_opportunity/won" '{"actualValue":{"amount":"750","currencyCode":"PLN"}}' ||
    fail "the opportunity was not won"
tells '"clientRole":"added"' "$api/crm/v1/opportunities/$lead_opportunity" || fail "Party's answer did not reach CRM"
tells '"roles":\["client"\]' "$party_api/party/v1/parties/$person" || fail "the person is not a client in Party"

step "Party's erasure of the person reaches CRM"
send DELETE "$party_api/party/v1/parties/$person/personal-data" '{}' || fail "Party did not erase the person"
tells '"title":null' "$api/crm/v1/opportunities/$lead_opportunity" || fail "the erasure did not reach CRM"

step "every consumer is running"
for consumer in "${consumers[@]}"; do
    [ "$(compose ps "$consumer" --format '{{.State}}')" = running ] || fail "$consumer is not running"
done

echo "OK"
