# archim/product-attribution-app

The runtime package of Product attribution ([ADR 0016](../../docs/adr/0016-runtime-packages.md),
[ADR 0024](../../docs/adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)): a Symfony kernel enabling
`archim/runtime-symfony-bundle`, `archim/security-symfony-bundle` and `archim/product-attribution-symfony-bundle`,
configured from the environment, and the image running every process of Product attribution. It holds no code but its
kernel, and is never published.

Product attribution's API is behind the `api` firewall
([ADR 0007](../../docs/adr/0007-authentication-with-symfony-security.md),
[ADR 0017](../../docs/adr/0017-access-module.md)): every request carries an access token of
`PRODUCT_ATTRIBUTION_ISSUER` for the audience `PRODUCT_ATTRIBUTION_AUDIENCE`, its keys found by discovery; what the
caller may do comes from its account in Access, as Product attribution knows it from Access's public events. Its
permissions reach Access through its catalogue, sent at every deploy.

Product attribution links products to the parties behind them only once it knows both: Party's and Product's public
events reach it over the Distributed Bus, and a deployment made after theirs gets their histories re-published, every
public event of theirs it listens to (below): from Party the registrations of people and organizations; from Product
the published and withdrawn definitions of product and package types, and the relationships added and invalidated
(the compositions).

## Running it

From the root of the repository:

```sh
docker compose --profile apps up -d --build
curl http://localhost:55084/ready
# Access's, Party's and Product's histories, for a Product attribution deployed after them (ADR 0010)
docker compose --profile apps run --rm --no-deps access-migrate bin/console archim:republish product_attribution \
    public.access.account_registered public.access.account_activated public.access.account_suspended \
    public.access.account_linked_to_party public.access.role_defined public.access.role_permissions_changed \
    public.access.role_removed public.access.role_granted public.access.role_revoked
docker compose --profile apps run --rm --no-deps party-migrate bin/console archim:republish product_attribution \
    public.party.person_registered public.party.organization_registered
docker compose --profile apps run --rm --no-deps product-migrate bin/console archim:republish product_attribution \
    public.product.product_type_version_published public.product.package_type_version_published \
    public.product.product_type_withdrawn public.product.package_type_withdrawn \
    public.product.product_relationship_added public.product.product_relationship_invalidated
# a token of the realm's first administrator
token=$(curl -fsS -d grant_type=password -d client_id=archim-test \
    -d username=anna@example.com -d password=anna-password \
    http://localhost:55480/realms/archim/protocol/openid-connect/token | sed -n 's/.*"access_token":"\([^"]*\)".*/\1/p')
curl http://localhost:55084/product-attribution/v1/parties/<partyId>/products -H "Authorization: Bearer $token"
```

`ARCHIM_PRODUCT_ATTRIBUTION_PORT` changes the port. `docker compose --profile apps down` stops it.

## Configuration

| Variable | Meaning |
|---|---|
| `APP_SECRET` | Symfony's secret |
| `DATABASE_URL` | Product attribution's PostgreSQL database, e.g. `pgsql://archim:archim@postgres:5432/archim_product_attribution` |
| `DATABASE_SERVER_VERSION` | its PostgreSQL version, `18` unless given |
| `AMQP_DSN` | the broker, e.g. `amqp://archim:archim@rabbitmq:5672/%2f` |
| `PRODUCT_ATTRIBUTION_ISSUER` | the OpenID Connect issuer whose tokens the API accepts, as they name it (`iss`), e.g. `https://id.example.com/realms/archim`; its keys are found by discovery |
| `PRODUCT_ATTRIBUTION_DISCOVERY` | where the issuer's discovery document is fetched, when the processes reach the provider at another address than the issuer its tokens name (`compose.yaml`: Keycloak inside the network); `PRODUCT_ATTRIBUTION_ISSUER` unless given |
| `PRODUCT_ATTRIBUTION_AUDIENCE` | the audience of its tokens, `archim-product-attribution` unless given |

The service name over the Distributed Bus is `product_attribution`.

## Processes

One image (`Dockerfile`, built from the root of the repository) runs every process, one per container, chosen by the
command:

| Command | Process |
|---|---|
| none | the HTTP API: FrankenPHP in classic mode on port `8080`, `/product-attribution/v1`, `/health`, `/ready` |
| `bin/console doctrine:migrations:migrate --no-interaction`, `bin/console ecotone:migration:database:setup --initialize=true`, then `bin/console archim:security:publish-catalogues` | the migrations and the step of every deploy (the permission catalogue, in the outbox for Access), once per deployment, before the other processes start |
| `bin/console ecotone:run product_attribution` | the Distributed Bus consumer: Party's and Product's public events, and the histories re-published to it |
| `bin/console ecotone:run product_attribution.party_events` | projects Party's public events: the parties a link may name |
| `bin/console ecotone:run product_attribution.product_events` | projects Product's public events: the products a link may name, and their compositions |
| `bin/console ecotone:run archim.public_events` | forwards the outbox of public events to the broker |
| `bin/console ecotone:run archim.republication` | forwards the re-publication of Product attribution's history to a new consumer |
| `bin/console ecotone:run security.access_events` | projects Access's public events: the accounts, roles and grants of the API's callers |
| `bin/console ecotone:run security.catalogues` | forwards the permission catalogue to Access, retried until Access can be reached |

`compose.yaml` at the root runs them as `product-attribution-migrate`, `product-attribution-api`,
`product-attribution-commands`, `product-attribution-party-events`, `product-attribution-product-events`,
`product-attribution-public-events`, `product-attribution-republication`, `product-attribution-access-events` and
`product-attribution-catalogues`, behind the profile `apps`.

## Dependencies

The `archim/*` packages come from `path` repositories (`../*`, copied, each mapped to `0.1.x-dev`); the lock is this
package's own. After changing the `composer.json` of a package Product attribution requires, refresh it:

```sh
composer update 'archim/*' -d packages/product-attribution-app
```

`composer app-locks` at the root checks every app's lock that way, refreshing a stale one; CI fails when the lock is
stale.

## Tests

`tests/smoke.sh` starts Access, Party and Product, then builds the image and starts every process of Product
attribution as a module deployed after them, and checks:

- the migrations and the deploy step run to the end, and again, and create Ecotone's tables;
- `/health` and `/ready` answer, and a request without an access token is refused (`401`);
- with Access's history re-published to it and its catalogue forwarded to Access, the first administrator of Access
  is let in with a token Keycloak issued;
- a party and a product (with a component) made before the deployment are unknown (`422`) until Party and Product
  re-publish their histories to it, and then linked, the composition known as well;
- a party and a product made once it runs reach it through the broker, and are linked;
- the public event of a link reaches the broker;
- every consumer keeps running.

CI runs it whenever the app, its bundle, the apps it runs next to or what its image is built from changes. Product
attribution's API is tested by the bundle's Behat scenarios.
