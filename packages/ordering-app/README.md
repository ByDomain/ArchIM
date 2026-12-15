# archim/ordering-app

The runtime package of Ordering ([ADR 0016](../../docs/adr/0016-runtime-packages.md),
[ADR 0024](../../docs/adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)): a Symfony kernel enabling
`archim/runtime-symfony-bundle`, `archim/security-symfony-bundle` and `archim/ordering-symfony-bundle`, configured
from the environment, and the image running every process of Ordering. It holds no code but its kernel, and is never
published.

Ordering's API is behind the `api` firewall ([ADR 0007](../../docs/adr/0007-authentication-with-symfony-security.md),
[ADR 0017](../../docs/adr/0017-access-module.md)): every request carries an access token of `ORDERING_ISSUER` for the
audience `ORDERING_AUDIENCE`, its keys found by discovery; what the caller may do comes from its account in Access, as
Ordering knows it from Access's public events. Its permissions reach Access through its catalogue, sent at every
deploy.

No process is fulfilled in this deployment. The fulfiller of an order's process is a module of another deployment: it
learns of the orders from Ordering's public events (`public.ordering.order_confirmed`, `order_line_removed`,
`order_cancelled`) and reports their progress to the service `ordering` over the Distributed Bus
(`ordering.update_fulfillment_state`). Ordering needs no other module's data, so it is deployed after Access only, and
re-publishes no history of its own (ADR 0010).

## Running it

From the root of the repository:

```sh
docker compose --profile apps up -d --build
curl http://localhost:55087/ready
# Access's history, for an Ordering deployed after it (ADR 0010)
docker compose --profile apps run --rm --no-deps access-migrate bin/console archim:republish ordering \
    public.access.account_registered public.access.account_activated public.access.account_suspended \
    public.access.account_linked_to_party public.access.role_defined public.access.role_permissions_changed \
    public.access.role_removed public.access.role_granted public.access.role_revoked
# a token of the realm's first administrator
token=$(curl -fsS -d grant_type=password -d client_id=archim-test \
    -d username=anna@example.com -d password=anna-password \
    http://localhost:55480/realms/archim/protocol/openid-connect/token | sed -n 's/.*"access_token":"\([^"]*\)".*/\1/p')
curl http://localhost:55087/ordering/v1/orders -H "Authorization: Bearer $token"
```

`ARCHIM_ORDERING_PORT` changes the port. `docker compose --profile apps down` stops it.

Keycloak imports the realm (`docker/keycloak`) only when its container is created: on a stack started before the realm
had the audience `archim-ordering`, every request answers `401` until `docker compose up -d --force-recreate keycloak`.

## Configuration

| Variable | Meaning |
|---|---|
| `APP_SECRET` | Symfony's secret |
| `DATABASE_URL` | Ordering's PostgreSQL database, e.g. `pgsql://archim:archim@postgres:5432/archim_ordering` |
| `DATABASE_SERVER_VERSION` | its PostgreSQL version, `18` unless given |
| `AMQP_DSN` | the broker, e.g. `amqp://archim:archim@rabbitmq:5672/%2f` |
| `ORDERING_ISSUER` | the OpenID Connect issuer whose tokens the API accepts, as they name it (`iss`), e.g. `https://id.example.com/realms/archim`; its keys are found by discovery |
| `ORDERING_DISCOVERY` | where the issuer's discovery document is fetched, when the processes reach the provider at another address than the issuer its tokens name (`compose.yaml`: Keycloak inside the network); `ORDERING_ISSUER` unless given |
| `ORDERING_AUDIENCE` | the audience of its tokens, `archim-ordering` unless given |

The service name over the Distributed Bus is `ordering`.

## Processes

One image (`Dockerfile`, built from the root of the repository) runs every process, one per container, chosen by the
command:

| Command | Process |
|---|---|
| none | the HTTP API: FrankenPHP in classic mode on port `8080`, `/ordering/v1`, `/health`, `/ready` |
| `bin/console doctrine:migrations:migrate --no-interaction`, `bin/console ecotone:migration:database:setup --initialize=true`, then `bin/console archim:security:publish-catalogues` | the migrations and the step of every deploy (the permission catalogue, in the outbox for Access), once per deployment, before the other processes start |
| `bin/console ecotone:run ordering` | the Distributed Bus consumer: the fulfillers' progress reports, and Access's history re-published to it |
| `bin/console ecotone:run ordering.replies_dbal` | takes the replies to orderers from the outbox once their change committed |
| `bin/console ecotone:run ordering.replies` | sends the replies to the deployments that asked, once their orders reached their final state |
| `bin/console ecotone:run archim.public_events` | forwards the outbox of public events to the broker |
| `bin/console ecotone:run security.access_events` | projects Access's public events: the accounts, roles and grants of the API's callers |
| `bin/console ecotone:run security.catalogues` | forwards the permission catalogue to Access, retried until Access can be reached |

`compose.yaml` at the root runs them as `ordering-migrate`, `ordering-api`, `ordering-commands`,
`ordering-replies-outbox`, `ordering-replies`, `ordering-public-events`, `ordering-access-events` and
`ordering-catalogues`, behind the profile `apps`. No process forwards a re-publication: Ordering has no history to
re-publish.

## Dependencies

The `archim/*` packages come from `path` repositories (`../*`, copied, each mapped to `0.1.x-dev`); the lock is this
package's own. After changing the `composer.json` of a package Ordering requires, refresh it:

```sh
composer update 'archim/*' -d packages/ordering-app
```

`composer app-locks` at the root checks every app's lock that way, refreshing a stale one; CI fails when the lock is
stale.

## Tests

`tests/smoke.sh` starts Access, then builds the image and starts every process of Ordering as a module deployed after
it. The smoke test plays the fulfiller of the orders' process, in a deployment of its own: it reads Ordering's public
events from a queue of the broker and reports progress over the Distributed Bus, as such a module does. It checks:

- the migrations and the deploy step run to the end, and again, and create Ecotone's tables;
- `/health` and `/ready` answer, and a request without an access token is refused (`401`);
- with Access's history re-published to it and its catalogue forwarded to Access, the first administrator of Access
  is let in with a token Keycloak issued;
- an order placed and confirmed reaches the fulfiller through the broker, as do a line removed from it with a reason
  and the cancellation of another confirmed order;
- the fulfiller's progress, through the broker, moves the order to processing, with the issue it reported, then to
  fulfilled; a failure cancels another order with the fulfiller's issue;
- every consumer keeps running.

An order placed over the HTTP API names no orderer to reply to, so the replies (`ordering.replies`) are tested by the
module's own tests over RabbitMQ (`ReplyOverDistributedBusIntegrationTest`). The smoke test leaves Ordering's processes
running, and they consume the queue of the service `ordering`: stop them (`docker compose --profile apps stop
ordering-api ordering-commands ordering-replies-outbox ordering-replies ordering-public-events ordering-access-events
ordering-catalogues`) before running the integration suite on the same broker, whose tests run as that service too.
CI runs the smoke test whenever the app, its bundle, the app it runs next to or what its image is built from changes.
Ordering's API is tested by the bundle's Behat scenarios.
