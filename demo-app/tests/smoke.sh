#!/usr/bin/env bash
# Smoke test of the demo's image (ADR 0019): from the root of the repository, with Docker Compose,
#   demo-app/tests/smoke.sh
# starts Access, then builds the demo's image and starts it next to it (compose.yaml, profile `apps`), and signs in as a
# browser does, with a jar of cookies. Checks that:
# - the demo answers /health, and sends someone not signed in to sign in, at the provider (authorization code with
#   PKCE, the browser's address of Keycloak);
# - the provider sends the browser back with a code, which the demo exchanges for the person's tokens, and the first
#   page greets the first administrator of Access (anna@example.com of the realm) with their account as Access tells it;
# - next to Party, whom Access's history is re-published to, Party's screens find parties by name, register an
#   organization through the demo's form (and show what Party refuses in it), and show a party;
# - next to Product, whom Access's history is re-published to too, Product's screens define the draft of a product type
#   through the demo's form (and show what Product refuses in it), publish it as its first version, refuse to publish
#   it again, and find it among the definitions valid now;
# - next to Catalog (and Product attribution, whose events it follows), Catalog's screens draft an entry of that product
#   type once Catalog knows it is published, publish it into the offer of web in Polish, and withdraw it from there;
# - next to CRM, CRM's screens record an interaction about the organization once CRM knows it (and show what CRM
#   refuses in it), find it on the organization's timeline and retract it; then give a person registered through the
#   demo a consent and withdraw it;
# - on CRM's image with the demo's sales pipeline (demo-app/compose.yaml), the selling screens open an opportunity with
#   the organization (and show what CRM refuses in it), move it, find it in the forecast and win it; then capture a
#   lead, qualify it and convert it into a party Party registers, with an opportunity;
# - signing out takes the token of the demo's own form, and ends the session at the provider too: the next sign-in asks
#   for the password again.
set -euo pipefail

demo="http://localhost:55090"
access=(access-api access-commands access-party-events access-provider-directory access-public-events access-republication)
party=(party-api party-commands party-public-events party-republication party-replies-outbox party-replies party-access-events
    party-catalogues)
product=(product-api product-commands product-housekeeping product-public-events product-republication product-access-events
    product-catalogues)
attribution=(product-attribution-api product-attribution-commands product-attribution-party-events
    product-attribution-product-events product-attribution-public-events product-attribution-republication
    product-attribution-access-events product-attribution-catalogues)
catalog=(catalog-api catalog-commands catalog-product-events catalog-product-attribution-events catalog-party-events
    catalog-housekeeping catalog-public-events catalog-republication catalog-access-events catalog-catalogues)
crm=(crm-api crm-commands crm-party-events crm-party-commands crm-public-events crm-republication crm-access-events
    crm-catalogues)
jar=$(mktemp)
trap 'rm -f "$jar"' EXIT

# the root's compose.yaml, CRM on the demo's image with its sales pipeline (demo-app/compose.yaml)
compose() { docker compose -f compose.yaml -f demo-app/compose.yaml --profile apps "$@"; }
fail() {
    echo "FAILED: $*" >&2
    compose ps -a >&2
    compose logs --no-color --tail 50 demo access-api party-api product-api catalog-api crm-api >&2
    exit 1
}
step() { echo "- $*"; }
browse() { curl -sS -c "$jar" -b "$jar" "$@"; }
# where an answer sends the browser, and its status
redirect() { browse -o /dev/null -w '%{http_code} %{redirect_url}\n' "$@"; }

step "the modules' databases"
# a PostgreSQL volume made before a module had its database (docker/postgres/init runs on an empty volume only)
compose up -d --wait postgres >/dev/null || fail "PostgreSQL did not start"
for database in archim_access archim_party archim_product archim_product_attribution archim_catalog archim_crm; do
    compose exec -T postgres psql -U archim -d archim -tAc "SELECT 1 FROM pg_database WHERE datname = '$database'" | grep -q 1 ||
        compose exec -T postgres psql -U archim -d archim -c "CREATE DATABASE $database OWNER archim" >/dev/null
done

step "Access, deployed first, Party, Product, Product attribution, Catalog, CRM and the demo"
# CRM's own image first, which the demo's CRM image adds the pipeline to
docker compose --profile apps build crm-api >/dev/null || fail "CRM's image was not built"
compose up -d --build --wait "${access[@]}" "${party[@]}" "${product[@]}" "${attribution[@]}" "${catalog[@]}" "${crm[@]}" demo ||
    fail "a module or the demo did not start"
for module in party product product_attribution catalog crm; do
    compose run --rm --no-deps access-migrate bin/console archim:republish "$module" \
        public.access.account_registered public.access.account_activated public.access.account_suspended \
        public.access.account_linked_to_party public.access.role_defined public.access.role_permissions_changed \
        public.access.role_removed public.access.role_granted public.access.role_revoked >/dev/null ||
        fail "Access's history cannot be re-published to $module"
done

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

step "Party's screens, once Party knows the first administrator's account"
name="Smoke $(date +%s%N)"
for _ in $(seq 30); do
    status=$(browse -o /dev/null -w '%{http_code}' --get --data-urlencode "name=$name" "$demo/parties")
    [ "$status" = 200 ] && break
    sleep 2
done
[ "$status" = 200 ] || fail "the search of parties answered $status, not 200"
grep -q 'No party is named so' <<<"$(browse --get --data-urlencode "name=$name" "$demo/parties")" || fail "a party named $name exists before it is registered"
form=$(browse "$demo/parties/new")
csrf=$(sed -n 's/.*name="_csrf_token" value="\([^"]*\)".*/\1/p' <<<"$form" | tail -1)
partyId=$(sed -n 's/.*name="partyId" value="\([^"]*\)".*/\1/p' <<<"$form")
[ -n "$csrf" ] && [ -n "$partyId" ] || fail "the form of a new party has no token or no id"
refused=$(browse -w '\n%{http_code}' --data-urlencode "_csrf_token=$csrf" -d "partyId=$partyId" -d kind=person -d firstName=Ewa -d lastName= "$demo/parties/new")
[ "$(tail -1 <<<"$refused")" = 422 ] || fail "a person without a last name answered $(tail -1 <<<"$refused"), not 422"
grep -q 'Party refused the registration: lastName must not be blank' <<<"$refused" || fail "the form shows no refusal of Party: $refused"
register() {
    redirect --data-urlencode "_csrf_token=$csrf" -d "partyId=$partyId" -d kind=organization --data-urlencode "name=$name" \
        -d 'roles[]=client' -d identifierType=VAT -d identifierValue=PL5260250995 "$demo/parties/new"
}
read -r status location < <(register)
[ "$status" = 303 ] && [ "$location" = "$demo/parties/$partyId" ] || fail "the registration answered $status $location, not a redirect to the party"
# a form sent twice (a double click, a browser sending it again) registers one party
read -r status again < <(register)
[ "$status" = 303 ] && [ "$again" = "$location" ] || fail "the form sent again answered $status $again, not the same party"
[ "$(browse --get --data-urlencode "name=$name" "$demo/parties" | grep -cE 'href="/parties/[0-9a-f-]{36}"')" = 1 ] ||
    fail "the form sent twice registered more than one party"
party=$(browse "$location")
grep -q "<h1>$name</h1>" <<<"$party" || fail "the party registered is not shown: $party"
grep -q 'PL5260250995' <<<"$party" || fail "the party is shown without its VAT number"
grep -q "$name" <<<"$(browse --get --data-urlencode "name=$name" -d kind=organization "$demo/parties")" || fail "the party registered is not found by its name"
[ "$(browse -o /dev/null -w '%{http_code}' "$demo/parties/00000000-0000-4000-8000-000000000000")" = 404 ] || fail "an unknown party is not a 404"

step "Product's screens, once Product knows the first administrator's account"
for _ in $(seq 30); do
    status=$(browse -o /dev/null -w '%{http_code}' "$demo/products")
    [ "$status" = 200 ] && break
    sleep 2
done
[ "$status" = 200 ] || fail "the definitions answered $status, not 200"
form=$(browse "$demo/products/new")
csrf=$(sed -n 's/.*name="_csrf_token" value="\([^"]*\)".*/\1/p' <<<"$form" | tail -1)
productId=$(sed -n 's/.*name="productId" value="\([^"]*\)".*/\1/p' <<<"$form")
[ -n "$csrf" ] && [ -n "$productId" ] || fail "the form of a new product type has no token or no id"
refused=$(browse -w '\n%{http_code}' --data-urlencode "_csrf_token=$csrf" -d "productId=$productId" -d name= -d trackingStrategy=IDENTICAL \
    -d unitSymbol=pcs -d unitName=pieces "$demo/products/new")
[ "$(tail -1 <<<"$refused")" = 422 ] || fail "a product type without a name answered $(tail -1 <<<"$refused"), not 422"
grep -q 'Product refused the draft: ' <<<"$refused" || fail "the form shows no refusal of Product: $refused"
read -r status location < <(redirect --data-urlencode "_csrf_token=$csrf" -d "productId=$productId" --data-urlencode "name=$name" \
    -d trackingStrategy=BATCH_TRACKED -d unitSymbol=pcs -d unitName=pieces -d 'features[0][name]=colour' \
    --data-urlencode 'features[0][values]=blue, black' -d 'features[0][mandatory]=1' "$demo/products/new")
[ "$status" = 303 ] && [ "$location" = "$demo/products/$productId" ] || fail "the draft answered $status $location, not a redirect to the product"
product=$(browse "$location")
grep -q 'Not published yet' <<<"$product" || fail "the product drafted is shown as published: $product"
grep -q 'colour' <<<"$product" || fail "the draft is shown without its feature"
publish=$(sed -n 's/.*name="_csrf_token" value="\([^"]*\)".*/\1/p' <<<"$product" | tail -1)
read -r status location < <(redirect --data-urlencode "_csrf_token=$publish" "$demo/products/$productId/publication")
[ "$status" = 303 ] && [ "$location" = "$demo/products/$productId" ] || fail "the publication answered $status $location"
grep -q 'Version 1, valid from' <<<"$(browse "$location")" || fail "the draft published is not version 1, valid now"
redirect --data-urlencode "_csrf_token=$publish" "$demo/products/$productId/publication" >/dev/null
grep -q "Product refused the publication: Definition $productId has no draft." <<<"$(browse "$location")" ||
    fail "a publication without a draft is not told as Product's refusal"
grep -q "/products/$productId\"" <<<"$(browse --get --data-urlencode "name=$name" -d kind=PRODUCT_TYPE "$demo/products")" ||
    fail "the product type published is not found among the definitions valid now"

step "Catalog's screens, once Catalog knows the first administrator's account and the product type published"
for _ in $(seq 30); do
    status=$(browse -o /dev/null -w '%{http_code}' "$demo/catalog")
    [ "$status" = 200 ] && break
    sleep 2
done
[ "$status" = 200 ] || fail "the offer answered $status, not 200"
grep -q 'None yet' <<<"$(browse "$demo/catalog/products/$productId")" || fail "the product type has entries before any is drafted"
form=$(browse "$demo/catalog/entries/new?product=$productId")
csrf=$(sed -n 's/.*name="_csrf_token" value="\([^"]*\)".*/\1/p' <<<"$form" | tail -1)
entryId=$(sed -n 's/.*name="entryId" value="\([^"]*\)".*/\1/p' <<<"$form")
[ -n "$csrf" ] && [ -n "$entryId" ] || fail "the form of a new entry has no token or no id"
# Catalog learns of a publication shortly after it: until then it refuses the entry, and the form says so
for _ in $(seq 30); do
    read -r status location < <(redirect --data-urlencode "_csrf_token=$csrf" -d "entryId=$entryId" -d "product=$productId" \
        -d locale=pl-PL --data-urlencode "name=$name" -d description=Smoke -d channels=web "$demo/catalog/entries/new")
    [ "$status" = 303 ] && break
    sleep 2
done
[ "$status" = 303 ] && [ "$location" = "$demo/catalog/entries/$entryId" ] || fail "the entry answered $status $location, not a redirect to it"
entry=$(browse "$location")
grep -q 'An entry of the catalog, <span class="tag">draft' <<<"$entry" || fail "the entry drafted is not a draft: $entry"
change=$(sed -n 's/.*name="_csrf_token" value="\([^"]*\)".*/\1/p' <<<"$entry" | sed -n 2p)
read -r status location < <(redirect --data-urlencode "_csrf_token=$change" "$demo/catalog/entries/$entryId/publication")
[ "$status" = 303 ] || fail "the publication answered $status"
grep -q 'An entry of the catalog, <span class="tag">published' <<<"$(browse "$location")" || fail "the entry is not published"
grep -q "/catalog/entries/$entryId\"" <<<"$(browse "$demo/catalog?channel=web&locale=pl-PL")" || fail "the entry published is not in the offer of web"
grep -q "/catalog/entries/$entryId\"" <<<"$(browse "$demo/catalog/products/$productId")" || fail "the entry is not among the product's"
read -r status location < <(redirect --data-urlencode "_csrf_token=$change" "$demo/catalog/entries/$entryId/withdrawal")
[ "$status" = 303 ] || fail "the withdrawal answered $status"
grep -q 'An entry of the catalog, <span class="tag">withdrawn' <<<"$(browse "$location")" || fail "the entry is not withdrawn"
! grep -q "/catalog/entries/$entryId\"" <<<"$(browse "$demo/catalog?channel=web&locale=pl-PL")" || fail "the entry withdrawn is still offered"

step "CRM's screens, once CRM knows the first administrator's account and the organization registered"
# the token of a form on the page (the sign-out form comes first), and a field of it
token() { sed -n 's/.*name="_csrf_token" value="\([^"]*\)".*/\1/p' <<<"$1" | tail -1; }
field() { sed -n 's/.*name="'"$2"'" value="\([^"]*\)".*/\1/p' <<<"$1"; }
for _ in $(seq 30); do
    status=$(browse -o /dev/null -w '%{http_code}' "$demo/crm/parties/$partyId/timeline")
    [ "$status" = 200 ] && break
    sleep 2
done
[ "$status" = 200 ] || fail "the organization's timeline answered $status, not 200"
grep -q "/crm/parties/$partyId/timeline\"" <<<"$(browse "$demo/parties/$partyId")" ||
    fail "the organization's page does not lead to its timeline"
form=$(browse "$demo/crm/interactions/new?about=$partyId")
interactionId=$(field "$form" interactionId)
occurredAt=$(field "$form" occurredAt)
[ -n "$(token "$form")" ] && [ -n "$interactionId" ] && [ -n "$occurredAt" ] || fail "the form of an interaction has no token, id or moment"
refused=$(browse -w '\n%{http_code}' --data-urlencode "_csrf_token=$(token "$form")" -d "interactionId=$interactionId" -d "about=$partyId" \
    -d kind=Call -d "occurredAt=$occurredAt" -d subject=Smoke "$demo/crm/interactions/new")
[ "$(tail -1 <<<"$refused")" = 422 ] && grep -q 'class="refused">CRM refused the interaction' <<<"$refused" ||
    fail "a kind CRM does not accept is not shown in the form"
read -r status location < <(redirect --data-urlencode "_csrf_token=$(token "$form")" -d "interactionId=$interactionId" -d "about=$partyId" \
    -d kind=call -d "occurredAt=$occurredAt" --data-urlencode "subject=$name call" "$demo/crm/interactions/new")
[ "$status" = 303 ] && [ "$location" = "$demo/crm/interactions/$interactionId" ] || fail "the interaction answered $status $location"
grep -q "/crm/interactions/$interactionId\"" <<<"$(browse "$demo/crm/parties/$partyId/timeline")" || fail "the interaction is not on the timeline"
read -r status _ < <(redirect --data-urlencode "_csrf_token=$(token "$(browse "$location")")" "$demo/crm/interactions/$interactionId/retraction")
[ "$status" = 303 ] || fail "the retraction answered $status"
grep -q 'tag">retracted' <<<"$(browse "$location")" || fail "the interaction is not retracted"
! grep -q "/crm/interactions/$interactionId\"" <<<"$(browse "$demo/crm/parties/$partyId/timeline")" || fail "the interaction retracted is still on the timeline"
form=$(browse "$demo/parties/new")
personId=$(field "$form" partyId)
read -r status _ < <(redirect --data-urlencode "_csrf_token=$(token "$form")" -d "partyId=$personId" -d kind=person -d firstName=Ewa \
    -d lastName=Smoke "$demo/parties/new")
[ "$status" = 303 ] || fail "the person answered $status"
page=$(browse "$demo/crm/persons/$personId/consents")
grep -q 'None given' <<<"$page" || fail "the person has consents before any is given"
# CRM learns of a person shortly after Party registers it: until then it refuses the consent, and the page says so
for _ in $(seq 30); do
    read -r status _ < <(redirect --data-urlencode "_csrf_token=$(token "$page")" -d purpose=marketing -d channel=email \
        -d legalBasis=consent -d sourceKind=web-form "$demo/crm/persons/$personId/consents")
    [ "$status" = 303 ] && break
    sleep 2
done
[ "$status" = 303 ] || fail "the consent answered $status"
grep -q 'tag">holds' <<<"$(browse "$demo/crm/persons/$personId/consents")" || fail "the consent given does not hold"
read -r status _ < <(redirect --data-urlencode "_csrf_token=$(token "$page")" "$demo/crm/persons/$personId/consents/marketing/email/withdrawal")
[ "$status" = 303 ] || fail "the withdrawal answered $status"
page=$(browse "$demo/crm/persons/$personId/consents")
grep -q 'withdrawn, ' <<<"$page" && ! grep -q 'tag">holds' <<<"$page" || fail "the consent is not withdrawn"

step "CRM's selling, on the demo's pipeline"
form=$(browse "$demo/crm/opportunities/new?party=$partyId")
opportunityId=$(field "$form" opportunityId)
closeOn=$(field "$form" expectedCloseOn)
[ -n "$(token "$form")" ] && [ -n "$opportunityId" ] && [ -n "$closeOn" ] || fail "the form of an opportunity has no token, id or day"
# the opportunity of the form at a stage, as the browser sends it
opportunity() {
    redirect --data-urlencode "_csrf_token=$(token "$form")" -d "opportunityId=$opportunityId" -d "party=$partyId" \
        --data-urlencode "title=$name deal" -d "stage=$1" -d amount=12000 -d currencyCode=PLN -d "expectedCloseOn=$closeOn" \
        "$demo/crm/opportunities/new"
}
refused=$(browse -w '\n%{http_code}' --data-urlencode "_csrf_token=$(token "$form")" -d "opportunityId=$opportunityId" \
    -d "party=$partyId" --data-urlencode "title=$name deal" -d stage=closing -d amount=12000 -d currencyCode=PLN \
    -d "expectedCloseOn=$closeOn" "$demo/crm/opportunities/new")
[ "$(tail -1 <<<"$refused")" = 422 ] && grep -q 'class="refused">CRM refused the opportunity' <<<"$refused" ||
    fail "a stage not in the pipeline is not shown in the form"
read -r status location < <(opportunity proposal)
[ "$status" = 303 ] && [ "$location" = "$demo/crm/opportunities/$opportunityId" ] || fail "the opportunity answered $status $location"
grep -q "/crm/opportunities/$opportunityId\"" <<<"$(browse "$demo/crm/opportunities?party=$partyId")" ||
    fail "the opportunity is not among the organization's"
page=$(browse "$location")
read -r status _ < <(redirect --data-urlencode "_csrf_token=$(token "$page")" -d stage=negotiation -d amount=15000 -d currencyCode=PLN \
    -d "expectedCloseOn=$closeOn" "$location")
[ "$status" = 303 ] || fail "the revision answered $status"
grep -q 'negotiation</span> 60%' <<<"$(browse "$location")" || fail "the opportunity is not moved to negotiation"
grep -q '<td>PLN</td>' <<<"$(browse "$demo/crm/forecast")" || fail "the forecast has no line in złoty"
read -r status _ < <(redirect --data-urlencode "_csrf_token=$(token "$page")" -d amount=14000 -d currencyCode=PLN "$location/won")
[ "$status" = 303 ] || fail "winning it answered $status"
grep -q 'An opportunity, <span class="tag">won' <<<"$(browse "$location")" || fail "the opportunity is not won"
page=$(browse "$demo/crm/leads")
leadId=$(field "$page" leadId)
read -r status location < <(redirect --data-urlencode "_csrf_token=$(token "$page")" -d "leadId=$leadId" -d kind=person -d firstName=Jan \
    -d "lastName=Smoke $leadId" "$demo/crm/leads")
[ "$status" = 303 ] && [ "$location" = "$demo/crm/leads/$leadId" ] || fail "the lead answered $status $location"
page=$(browse "$location")
read -r status _ < <(redirect --data-urlencode "_csrf_token=$(token "$page")" "$location/qualification")
[ "$status" = 303 ] || fail "the qualification answered $status"
page=$(browse "$location")
grep -q 'A lead, <span class="tag">qualified' <<<"$page" || fail "the lead is not qualified"
read -r status _ < <(redirect --data-urlencode "_csrf_token=$(token "$page")" -d "title=Smoke conversion" -d stage=qualification \
    -d amount=5000 -d currencyCode=PLN -d "expectedCloseOn=$closeOn" "$location/conversion")
[ "$status" = 303 ] || fail "the conversion answered $status"
# converting until Party registers its party
for _ in $(seq 30); do
    page=$(browse "$location")
    grep -q 'A lead, <span class="tag">converted' <<<"$page" && break
    sleep 2
done
grep -q 'A lead, <span class="tag">converted' <<<"$page" || fail "the lead is not converted"
grep -qE '/parties/[0-9a-f-]{36}"' <<<"$page" && grep -qE '/crm/opportunities/[0-9a-f-]{36}"' <<<"$page" ||
    fail "the lead converted names no party or no opportunity"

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
