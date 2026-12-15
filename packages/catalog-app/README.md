# archim/catalog-app

The runtime package of Catalog ([ADR 0016](../../docs/adr/0016-runtime-packages.md),
[ADR 0024](../../docs/adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)): a Symfony kernel enabling
`archim/runtime-symfony-bundle`, `archim/security-symfony-bundle` and `archim/catalog-symfony-bundle`, configured from
the environment, and the image running every process of Catalog. It holds no code but its kernel, and is never
published.

Catalog's API is behind the `api` firewall ([ADR 0007](../../docs/adr/0007-authentication-with-symfony-security.md),
[ADR 0017](../../docs/adr/0017-access-module.md)): every request carries an access token of `CATALOG_ISSUER` for the
audience `CATALOG_AUDIENCE`, its keys found by discovery; what the caller may do comes from its account in Access, as
Catalog knows it from Access's public events. Its permissions reach Access through its catalogue, sent at every deploy.

Catalog offers the products Product publishes, related as Product relates them, with the parties Product attribution
links to them, named as Party names them: their public events reach it over the Distributed Bus, and a deployment made
after theirs gets their histories re-published, every public event of theirs it listens to (below): from Product the
published and withdrawn definitions of product and package types and the relationships added and invalidated; from
Product attribution the links added and invalidated; from Party the registrations of people and organizations, the
personal data updated and erased, and the names of organizations changed.

What an entry needs in a channel to be complete is the customer's, written per channel in
`config/packages/archim.php` (`archim_catalog.completeness`, see the bundle's README); none unless written.

## Running it

From the root of the repository:

```sh
docker compose --profile apps up -d --build
curl http://localhost:55085/ready
# Access's, Party's, Product's and Product attribution's histories, for a Catalog deployed after them (ADR 0010)
docker compose --profile apps run --rm --no-deps access-migrate bin/console archim:republish catalog \
    public.access.account_registered public.access.account_activated public.access.account_suspended \
    public.access.account_linked_to_party public.access.role_defined public.access.role_permissions_changed \
    public.access.role_removed public.access.role_granted public.access.role_revoked
docker compose --profile apps run --rm --no-deps party-migrate bin/console archim:republish catalog \
    public.party.person_registered public.party.personal_data_updated public.party.personal_data_erased \
    public.party.organization_registered public.party.organization_name_changed
docker compose --profile apps run --rm --no-deps product-migrate bin/console archim:republish catalog \
    public.product.product_type_version_published public.product.package_type_version_published \
    public.product.product_type_withdrawn public.product.package_type_withdrawn \
    public.product.product_relationship_added public.product.product_relationship_invalidated
docker compose --profile apps run --rm --no-deps product-attribution-migrate bin/console archim:republish catalog \
    public.product_attribution.product_party_link_added public.product_attribution.product_party_link_invalidated
# a token of the realm's first administrator
token=$(curl -fsS -d grant_type=password -d client_id=archim-test \
    -d username=anna@example.com -d password=anna-password \
    http://localhost:55480/realms/archim/protocol/openid-connect/token | sed -n 's/.*"access_token":"\([^"]*\)".*/\1/p')
curl 'http://localhost:55085/catalog/v1/offer?channel=web&locale=pl-PL' -H "Authorization: Bearer $token"
```

`ARCHIM_CATALOG_PORT` changes the port. `docker compose --profile apps down` stops it.

Keycloak imports the realm (`docker/keycloak`) only when its container is created: on a stack started before the realm
had the audience `archim-catalog`, every request answers `401` until `docker compose up -d --force-recreate keycloak`.

## Configuration

| Variable | Meaning |
|---|---|
| `APP_SECRET` | Symfony's secret |
| `DATABASE_URL` | Catalog's PostgreSQL database, e.g. `pgsql://archim:archim@postgres:5432/archim_catalog` |
| `DATABASE_SERVER_VERSION` | its PostgreSQL version, `18` unless given |
| `AMQP_DSN` | the broker, e.g. `amqp://archim:archim@rabbitmq:5672/%2f` |
| `CATALOG_ISSUER` | the OpenID Connect issuer whose tokens the API accepts, as they name it (`iss`), e.g. `https://id.example.com/realms/archim`; its keys are found by discovery |
| `CATALOG_DISCOVERY` | where the issuer's discovery document is fetched, when the processes reach the provider at another address than the issuer its tokens name (`compose.yaml`: Keycloak inside the network); `CATALOG_ISSUER` unless given |
| `CATALOG_AUDIENCE` | the audience of its tokens, `archim-catalog` unless given |

The service name over the Distributed Bus is `catalog`.

## Processes

One image (`Dockerfile`, built from the root of the repository) runs every process, one per container, chosen by the
command:

| Command | Process |
|---|---|
| none | the HTTP API: FrankenPHP in classic mode on port `8080`, `/catalog/v1`, `/health`, `/ready` |
| `bin/console doctrine:migrations:migrate --no-interaction`, `bin/console ecotone:migration:database:setup --initialize=true`, then `bin/console archim:security:publish-catalogues` | the migrations and the step of every deploy (the permission catalogue, in the outbox for Access), once per deployment, before the other processes start |
| `bin/console ecotone:run catalog` | the Distributed Bus consumer: Product's, Product attribution's and Party's public events, and the histories re-published to it |
| `bin/console ecotone:run catalog.product_events` | projects Product's public events: the published versions entries offer, their relationships, the withdrawals |
| `bin/console ecotone:run catalog.product_attribution_events` | projects Product attribution's public events: the parties of a product |
| `bin/console ecotone:run catalog.party_events` | projects Party's public events: the names of those parties |
| `bin/console ecotone:run catalog.housekeeping` | withdraws the entries of a definition Product withdraws |
| `bin/console ecotone:run archim.public_events` | forwards the outbox of public events to the broker |
| `bin/console ecotone:run archim.republication` | forwards the re-publication of Catalog's history to a new consumer |
| `bin/console ecotone:run security.access_events` | projects Access's public events: the accounts, roles and grants of the API's callers |
| `bin/console ecotone:run security.catalogues` | forwards the permission catalogue to Access, retried until Access can be reached |

`compose.yaml` at the root runs them as `catalog-migrate`, `catalog-api`, `catalog-commands`, `catalog-product-events`,
`catalog-product-attribution-events`, `catalog-party-events`, `catalog-housekeeping`, `catalog-public-events`,
`catalog-republication`, `catalog-access-events` and `catalog-catalogues`, behind the profile `apps`.

## Dependencies

The `archim/*` packages come from `path` repositories (`../*`, copied, each mapped to `0.1.x-dev`); the lock is this
package's own. After changing the `composer.json` of a package Catalog requires, refresh it:

```sh
composer update 'archim/*' -d packages/catalog-app
```

`composer app-locks` at the root checks every app's lock that way, refreshing a stale one; CI fails when the lock is
stale.

## Tests

`tests/smoke.sh` starts Access, Party, Product and Product attribution, then builds the image and starts every process
of Catalog as a module deployed after them, and checks:

- the migrations and the deploy step run to the end, and again, and create Ecotone's tables;
- `/health` and `/ready` answer, and a request without an access token is refused (`401`);
- with Access's history re-published to it and its catalogue forwarded to Access, the first administrator of Access
  is let in with a token Keycloak issued;
- a product made before the deployment is unknown (`422`) until Product re-publishes its history to it; with Party's,
  Product's and Product attribution's histories re-published, every public event of theirs Catalog listens to, its
  entry is drafted and published, and its related offer and its manufacturer, named, are told;
- the public event of an entry reaches the broker;
- what they publish once it runs reaches it through the broker: a product published since is offered, the
  manufacturer's new name is told, the end of a link and of a relationship take them away, and the withdrawal of a
  definition withdraws its entry;
- every consumer keeps running.

CI runs it whenever the app, its bundle, the apps it runs next to or what its image is built from changes. Catalog's
API is tested by the bundle's Behat scenarios.
