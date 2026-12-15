# archim/party-app

The runtime package of Party ([ADR 0016](../../docs/adr/0016-runtime-packages.md),
[ADR 0024](../../docs/adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)): a Symfony kernel enabling
`archim/runtime-symfony-bundle`, `archim/security-symfony-bundle` and `archim/party-symfony-bundle`, configured from
the environment, and the image running every process of Party. It holds no code but its kernel, and is never
published.

Party's API is behind the `api` firewall ([ADR 0007](../../docs/adr/0007-authentication-with-symfony-security.md),
[ADR 0017](../../docs/adr/0017-access-module.md)): every request carries an access token of `PARTY_ISSUER` for the
audience `PARTY_AUDIENCE`, its keys found by discovery; what the caller may do comes from its account in Access, as
Party knows it from Access's public events. Party's permissions reach Access through its catalogue, sent at every
deploy.

## Running it

From the root of the repository:

```sh
docker compose --profile apps up -d --build
curl http://localhost:55081/ready
# Access's history, for a Party deployed after it (ADR 0010)
docker compose --profile apps run --rm --no-deps access-migrate bin/console archim:republish party \
    public.access.account_registered public.access.account_activated public.access.account_suspended \
    public.access.account_linked_to_party public.access.role_defined public.access.role_permissions_changed \
    public.access.role_removed public.access.role_granted public.access.role_revoked
# a token of the realm's first administrator
token=$(curl -fsS -d grant_type=password -d client_id=archim-test \
    -d username=anna@example.com -d password=anna-password \
    http://localhost:55480/realms/archim/protocol/openid-connect/token | sed -n 's/.*"access_token":"\([^"]*\)".*/\1/p')
curl -X PUT http://localhost:55081/party/v1/parties/$(cat /proc/sys/kernel/random/uuid) \
     -H "Authorization: Bearer $token" -H 'Content-Type: application/json' -d '{"kind":"person","firstName":"Ewa","lastName":"Nowak"}'
```

`ARCHIM_PARTY_PORT` changes the port. `docker compose --profile apps down` stops Party.

## Configuration

| Variable | Meaning |
|---|---|
| `APP_SECRET` | Symfony's secret |
| `DATABASE_URL` | Party's PostgreSQL database, e.g. `pgsql://archim:archim@postgres:5432/archim_party` |
| `DATABASE_SERVER_VERSION` | its PostgreSQL version, `18` unless given |
| `AMQP_DSN` | the broker, e.g. `amqp://archim:archim@rabbitmq:5672/%2f` |
| `PARTY_ISSUER` | the OpenID Connect issuer whose tokens the API accepts, as they name it (`iss`), e.g. `https://id.example.com/realms/archim`; its keys are found by discovery |
| `PARTY_DISCOVERY` | where the issuer's discovery document is fetched, when the processes reach the provider at another address than the issuer its tokens name (`compose.yaml`: Keycloak inside the network); `PARTY_ISSUER` unless given |
| `PARTY_AUDIENCE` | the audience of Party's tokens, `archim-party` unless given |

The service name over the Distributed Bus is `party`.

## Processes

One image (`Dockerfile`, built from the root of the repository) runs every process, one per container, chosen by the
command:

| Command | Process |
|---|---|
| none | the HTTP API: FrankenPHP in classic mode on port `8080`, `/party/v1`, `/health`, `/ready` |
| `bin/console doctrine:migrations:migrate --no-interaction`, `bin/console ecotone:migration:database:setup --initialize=true`, then `bin/console archim:security:publish-catalogues` | the migrations and the step of every deploy (Party's permission catalogue, in the outbox for Access), once per deployment, before the other processes start |
| `bin/console ecotone:run party` | the Distributed Bus consumer: commands from other deployments |
| `bin/console ecotone:run archim.public_events` | forwards the outbox of public events to the broker |
| `bin/console ecotone:run archim.republication` | forwards the re-publication of Party's history to a new consumer |
| `bin/console ecotone:run party.replies_dbal` | forwards Party's replies to the broker |
| `bin/console ecotone:run party.replies` | sends Party's replies to the deployments that asked |
| `bin/console ecotone:run security.access_events` | projects Access's public events: the accounts, roles and grants of the API's callers |
| `bin/console ecotone:run security.catalogues` | forwards Party's permission catalogue to Access, retried until Access can be reached |

`compose.yaml` at the root runs them as `party-migrate`, `party-api`, `party-commands`, `party-public-events`,
`party-republication`, `party-replies-outbox`, `party-replies`, `party-access-events` and `party-catalogues`, behind
the profile `apps`.

A Party deployed after Access needs Access's history: run `archim:republish party public.access.…` (the nine public
events of Access) in Access's deployment once Party runs.

## Dependencies

The `archim/*` packages come from `path` repositories (`../*`, copied, each mapped to `0.1.x-dev`); the lock is this
package's own. After changing the `composer.json` of a package Party requires, refresh it:

```sh
composer update 'archim/*' -d packages/party-app
```

`composer app-locks` at the root checks every app's lock that way, refreshing a stale one; CI fails when the lock is
stale.

## Tests

`tests/smoke.sh` builds the image, starts every process next to Access and Keycloak and checks:

- the migrations and the deploy step run to the end, and again, and create Ecotone's tables;
- `/health` and `/ready` answer, and a request without an access token is refused (`401`);
- with Access's history re-published to Party and Party's catalogue forwarded to Access, the first administrator of
  Access is let in with a token Keycloak issued, and registers and reads a person;
- the public event reaches the broker;
- every consumer keeps running.

CI runs it whenever the app, its bundle or what its image is built from changes. Party's API is tested by the
bundle's Behat scenarios.
