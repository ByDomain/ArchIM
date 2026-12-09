# archim/party-app

The runtime package of Party ([ADR 0016](../../docs/adr/0016-runtime-packages.md),
[ADR 0024](../../docs/adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)): a Symfony kernel enabling
`archim/runtime-symfony-bundle` and `archim/party-symfony-bundle`, configured from the environment, and the image
running every process of Party. It holds no code but its kernel, and is never published.

Until the `api` firewall comes (phase 11c), the API has no authentication: run it only locally.

## Running it

From the root of the repository:

```sh
docker compose --profile apps up -d --build
curl http://localhost:55081/ready
curl -X PUT http://localhost:55081/party/v1/parties/$(cat /proc/sys/kernel/random/uuid) \
     -H 'Content-Type: application/json' -d '{"kind":"person","firstName":"Ewa","lastName":"Nowak"}'
```

`ARCHIM_PARTY_PORT` changes the port. `docker compose --profile apps down` stops Party.

## Configuration

| Variable | Meaning |
|---|---|
| `APP_SECRET` | Symfony's secret |
| `DATABASE_URL` | Party's PostgreSQL database, e.g. `pgsql://archim:archim@postgres:5432/archim_party` |
| `DATABASE_SERVER_VERSION` | its PostgreSQL version, `18` unless given |
| `AMQP_DSN` | the broker, e.g. `amqp://archim:archim@rabbitmq:5672/%2f` |

The service name over the Distributed Bus is `party`.

## Processes

One image (`Dockerfile`, built from the root of the repository) runs every process, one per container, chosen by the
command:

| Command | Process |
|---|---|
| none | the HTTP API: FrankenPHP in classic mode on port `8080`, `/party/v1`, `/health`, `/ready` |
| `bin/console doctrine:migrations:migrate --no-interaction` then `bin/console ecotone:migration:database:setup --initialize=true` | the migrations, once per deployment, before the other processes start |
| `bin/console ecotone:run party` | the Distributed Bus consumer: commands from other deployments |
| `bin/console ecotone:run archim.public_events` | forwards the outbox of public events to the broker |
| `bin/console ecotone:run archim.republication` | forwards the re-publication of Party's history to a new consumer |
| `bin/console ecotone:run party.replies_dbal` | forwards Party's replies to the broker |
| `bin/console ecotone:run party.replies` | sends Party's replies to the deployments that asked |

`compose.yaml` at the root runs them as `party-migrate`, `party-api`, `party-commands`, `party-public-events`,
`party-republication`, `party-replies-outbox` and `party-replies`, behind the profile `apps`.

## Dependencies

The `archim/*` packages come from `path` repositories (`../*`, copied, each mapped to `0.1.x-dev`); the lock is this
package's own. After changing the `composer.json` of a package Party requires, refresh it:

```sh
composer update 'archim/*' -d packages/party-app
```

`composer app-locks` at the root checks every app's lock that way, refreshing a stale one; CI fails when the lock is
stale.

## Tests

`tests/smoke.sh` builds the image, starts every process and checks:

- the migrations run to the end, and again, and create Ecotone's tables;
- `/health` and `/ready` answer;
- a person is registered and read;
- the public event reaches the broker;
- every consumer keeps running.

CI runs it whenever the app, its bundle or what its image is built from changes. Party's API is tested by the
bundle's Behat scenarios.
