# archim/demo-app

ArchIM's demo ([ADR 0019](../docs/adr/0019-user-interfaces-on-the-modules-apis.md)): a Symfony application with Twig
acting as a backend for frontend. It signs people in at the OpenID Connect provider as a confidential client
(authorization code with PKCE), keeps their tokens in its session on the server and calls the modules' public HTTP APIs
with their access token, as any other client would. The browser never holds a token. It uses no archim/* package, has
a `vendor/` of its own, and is never published.

So far it signs people in and out, shows who is signed in, as Access tells it (`GET /access/v1/me`), and has the screens
of Party, Product, Catalog and CRM. The screens
of the other modules come next, module by module, then the demo data.

## Running it

From the root of the repository, next to Access, which it asks who is signed in, and the modules whose screens are to
be used, Party, Product, Catalog and CRM here, with Product attribution, whose events Catalog follows. CRM runs on its
image with the demo's sales pipeline (`crm/`: CRM's image ships none, a customer's deployment writes its own), by
`compose.yaml` here over the root's:

```sh
docker compose --profile apps build crm-api      # CRM's image, which the demo's CRM image adds the pipeline to
docker compose -f compose.yaml -f demo-app/compose.yaml --profile apps up -d --build --wait access-api access-commands access-party-events \
    access-provider-directory access-public-events access-republication \
    party-api party-commands party-public-events party-republication party-replies-outbox party-replies \
    party-access-events party-catalogues \
    product-api product-commands product-housekeeping product-public-events product-republication \
    product-access-events product-catalogues \
    product-attribution-api product-attribution-commands product-attribution-party-events \
    product-attribution-product-events product-attribution-public-events product-attribution-republication \
    product-attribution-access-events product-attribution-catalogues \
    catalog-api catalog-commands catalog-product-events catalog-product-attribution-events catalog-party-events \
    catalog-housekeeping catalog-public-events catalog-republication catalog-access-events catalog-catalogues \
    crm-api crm-commands crm-party-events crm-party-commands crm-public-events crm-republication crm-access-events \
    crm-catalogues demo
# Access's history, for each of them to know the accounts (ADR 0010)
for module in party product product_attribution catalog crm; do
    docker compose --profile apps run --rm --no-deps access-migrate bin/console archim:republish "$module" \
        public.access.account_registered public.access.account_activated public.access.account_suspended \
        public.access.account_linked_to_party public.access.role_defined public.access.role_permissions_changed \
        public.access.role_removed public.access.role_granted public.access.role_revoked
done
```

Started together, Catalog and CRM follow what Party, Product and Product attribution publish from then on. Started
later than them, each gets their histories the same way, from each of them: the README of `catalog-app` and of
`crm-app` have the commands.

Open http://localhost:55090 and sign in as `anna@example.com` with the password `anna-password`, Access's first
administrator. The port is fixed: the realm's client `archim-demo` sends the browser back to that address only.
`docker compose --profile apps stop demo` stops the demo.

## The screens

Each screen calls a module's public HTTP API with the person's access token; what the module answers is what the page
shows, so the demo checks nothing the module checks.

- **Parties** (`/parties`, Party's API): parties found by a name or a part of one (`GET /party/v1/parties?name=…`,
  optionally of one kind), a party with its names, roles, registered identifiers and addresses, and the form
  registering a person or an organization (`PUT /party/v1/parties/{partyId}`, with the roles ticked and at most one
  registered identifier). The party's id is chosen when the form is shown and goes with it, so a form sent twice (a
  double click, a browser sending it again) registers one party: Party answers the second as the party is. What
  Party refuses in a registration (`400`, `409`, `422`) shows in the form, with what was filled in.
- **Products** (`/products`, Product's API): the definitions with a version valid now (`GET /product/v1/definitions`,
  by a name and a kind when given, the first 50 by name), a definition with the version valid now, its draft and
  every version, the form defining the draft of a new product type (`PUT /product/v1/definitions/{productId}/draft`:
  its name and description, how its items are tracked, its unit and up to three features, each taking the values
  listed or any text; it applies always), and publishing the draft as the next version, valid from now
  (`POST …/versions`). The product's id, a UUID, is chosen with the form, as a party's is. What Product refuses in a
  draft shows in the form, and in a publication (no draft any more, for one) on the definition's page: a second click
  on "Publish" shows the version the first one published, and that the draft is gone. Package types,
  withdrawals and the relationships between products are Product's API's; the demo does not show them yet.
- **Catalog** (`/catalog`, Catalog's API): what a channel offers now in a locale (`GET /catalog/v1/offer`, `web` in
  `pl-PL` unless asked otherwise), with the version of each product valid now; from a product's page, every entry of it
  (`GET /catalog/v1/products/{productId}/entries`) and the form drafting a new one (`PUT /catalog/v1/entries/{entryId}`:
  a name and a description in one locale and its channels; it is valid always, with no metadata and no categories);
  an entry with publishing it and withdrawing it from now (`PUT …/publication`, `PUT …/withdrawal`). The entry's id is
  chosen with the form. Catalog drafts an entry only of a definition it knows as published: shortly after a
  publication it still refuses one, and the form says so. What Catalog refuses in a publication (no channel or no
  text, for one) shows on the entry's page. Revising an entry, its completeness, the incomplete entries, the
  categories and the related offers are Catalog's API's; the demo does not show them yet.
- **CRM** (CRM's API), from a party's page: its timeline (`GET /crm/v1/parties/{partyId}/timeline`, 20 interactions at
  a time, latest first, then the earlier ones, those that happened before the last one shown: one at the same moment
  as it, beyond the 20, is skipped, as CRM's API pages the timeline by moment alone), recording an interaction about it (`PUT /crm/v1/interactions/{id}`:
  its kind, when it happened, a subject and notes; no participants), an interaction with retracting it (`DELETE`);
  and from a person's page their consents, every grant of terms as given (`GET /crm/v1/consents/{personId}`), giving
  one from now (`PUT …/{purpose}/{channel}`: its legal basis, its source and, optionally, until when) and withdrawing
  one that holds (`DELETE`). The interaction's id is chosen with the form. Moments are filled in in `DEMO_TIME_ZONE`
  and sent in UTC; one that is no moment there (02:30 when summer time starts, for one) the form refuses. CRM takes part only with parties it knows: shortly after Party registers one it still refuses an
  interaction or a consent, and the form says so. Participants, amending an interaction, a consent in force at a
  moment are CRM's API's; the demo does not show them yet.
- **Sales** (`/crm/opportunities`, CRM's API, on the demo's pipeline: qualification 10%, proposal 30%, negotiation
  60%, commitment 90%): the open opportunities by the day they are expected to close (`GET /crm/v1/opportunities`, of
  a party from its page), opening one with a party CRM knows (`PUT /crm/v1/opportunities/{id}`: its title, stage and
  plan, an expected value, the day it is expected to close and a next step), an opportunity with moving it and
  revising its plan (the same `PUT`, whom it is with and its title as CRM gave them), winning it for a value and
  losing it for a reason (`PUT …/won`, `PUT …/lost`); the forecast of a period, from today for three months unless
  asked (`GET /crm/v1/forecast`); the leads, of a status when asked (`GET /crm/v1/leads`), capturing one, a person or
  an organization (`PUT /crm/v1/leads/{id}`), qualifying and disqualifying it, and converting it into a party CRM
  knows or one Party registers from the prospect, with an opportunity (`POST …/conversion`: converting until Party
  answers). The ids of an opportunity and a lead are chosen with their forms; days are calendar days. What CRM refuses
  shows in the form, or on the page a change was asked from. Linking an interaction to an opportunity, the accuracy of
  the forecast and erasing a lead's personal data are CRM's API's; the demo does not show them yet.
- A page a module does not let the person see answers `403` and says so (with what to do when the module does not
  know their account yet, `account-not-known`), a party, a definition, an entry, an interaction, an opportunity or a lead that does not exist `404`, and a module not started, or
  failing, `502`: the demo runs without the modules whose screens are not used. A module that does not accept the
  access token (`401`: the session ended at the provider, for example) ends the sign-in: the person signs in again.
- Moments, given by the modules in UTC, are shown in `DEMO_TIME_ZONE`; a moment filled in a form is taken in it and sent
  in UTC.
- The pages are styled by [Pico CSS](https://picocss.com) 2.1.1 (MIT, its licence next to it), kept in `public/pico`
  and served as it is: no build of assets, no CDN. It styles semantic HTML, so the templates need few classes; the
  demo's own rules are in `templates/base.html.twig`. Another version replaces the file.

## How it signs in

- `/` and every other page ask for someone signed in: the demo sends the browser to `/sign-in`, which sends it to the
  provider's authorisation endpoint with a code challenge (`S256`), the verifier kept in the session.
- The provider sends the browser back to `/sign-in/callback` with a code. The demo exchanges it, with its secret and
  the verifier, for the person's tokens, reads who they are from the provider's user details (`sub`, `name`) and keeps
  the tokens in its session.
- Before calling a module, the demo refreshes the access token when it ends within 30 seconds, keeping the refresh
  token and the ID token when the provider gives none. A refresh the provider refuses ends the sign-in: the next page
  asks to sign in again.
- Signing out is a form of the demo's own, posted to `/sign-out` with a CSRF token of the session, so that no other
  page can sign the person out. It forgets the tokens and ends the session at the provider too (its end-of-session
  endpoint, with the ID token as the hint), which sends the browser back to `/`.
- The demo reads no claim of the ID token, and so does not validate it: it is only the hint of the end of session.
  Who is signed in comes from the provider's user details, and what they hold from Access, which checks the access
  token. A client that reads the ID token's claims validates it first (signature, `iss`, `aud`, `nonce`).
- The provider's endpoints come from its discovery document (`DEMO_DISCOVERY`), so another provider needs only its
  configuration and a client like `archim-demo`
  ([configuring an OpenID Connect provider](../docs/guides/configuring-an-openid-connect-provider.md#the-clients)).

## Configuration

| Variable | Meaning |
|---|---|
| `APP_SECRET` | Symfony's secret |
| `DEMO_DISCOVERY` | where the demo reads the provider's discovery document: its issuer, or the address at which the demo reaches the provider when the browser reaches it at another (locally `http://keycloak:8080/realms/archim`: the authorisation endpoint is then the browser's, those of the tokens the demo's) |
| `DEMO_CLIENT_ID` | the confidential client the demo signs people in as, `archim-demo` unless given; its tokens carry the audiences of every module the demo calls |
| `DEMO_CLIENT_SECRET` | its secret |
| `DEMO_ACCESS_URL` | where the demo reaches Access's API, for example `http://access-api:8080` |
| `DEMO_PARTY_URL` | where it reaches Party's, for example `http://party-api:8080` |
| `DEMO_PRODUCT_URL` | where it reaches Product's, for example `http://product-api:8080` |
| `DEMO_CATALOG_URL` | where it reaches Catalog's, for example `http://catalog-api:8080` |
| `DEMO_CRM_URL` | where it reaches CRM's, for example `http://crm-api:8080` |
| `DEMO_TIME_ZONE` | the time zone the pages show moments in and the forms take them in, `UTC` unless given (locally `ARCHIM_DEMO_TIME_ZONE`), for example `Europe/Warsaw` |

## Tests

```sh
composer install -d demo-app
demo-app/vendor/bin/phpunit -c demo-app
demo-app/vendor/bin/phpstan analyse -c demo-app/phpstan.neon.dist
demo-app/tests/smoke.sh
```

The unit tests cover the provider's endpoints from discovery, the tokens and their refresh, the calls to the modules,
the screens and their errors, and signing out, with the provider's and the modules' answers mocked. The smoke test
builds the image, starts it next to Access, Party, Product, Product attribution, Catalog and CRM and uses it as a
browser does, against the local Keycloak: it signs in, finds, registers and shows a party, defines, publishes and finds
a product type, drafts, publishes and withdraws an entry of it in the catalog, opens, moves and wins an opportunity
and converts a lead on the demo's pipeline, records and retracts an interaction on
the party's timeline, gives a person a consent and withdraws it, and signs out. CI runs all of them on every change of
the demo, of the runtime package of Access, Party, Product, Product attribution, Catalog or CRM or of what
builds and runs the images.
