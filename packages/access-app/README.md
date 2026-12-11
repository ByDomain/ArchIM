# archim/access-app

The runtime package of Access ([ADR 0016](../../docs/adr/0016-runtime-packages.md),
[ADR 0024](../../docs/adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)): a Symfony kernel enabling
`archim/runtime-symfony-bundle`, Symfony Security and `archim/access-symfony-bundle`, configured from the environment,
and the image running every process of Access. It holds no code but its kernel, and is never published.

## Running it

From the root of the repository:

```sh
docker compose --profile apps up -d --build
curl http://localhost:55082/ready
```

Every request to `/access/v1` takes an access token of the trusted issuer for the audience `archim-access`: `GET
/access/v1/me` registers the caller, and the administration of accounts needs an active account holding Access's
permissions (the first administrator comes with a later part of phase 11b). In `compose.yaml` the
issuer is the Keycloak of the file as the processes reach it, `http://keycloak:8080/realms/archim`: a token is of that
issuer only when it was asked for at that address, from inside the network, for example:

```sh
token=$(docker compose exec -T access-api curl -fsS -d grant_type=password -d client_id=archim-test \
    -d username=anna@example.com -d password=anna-password \
    http://keycloak:8080/realms/archim/protocol/openid-connect/token | jq -r .access_token)
curl -H "Authorization: Bearer $token" http://localhost:55082/access/v1/me
```

`ARCHIM_ACCESS_PORT` changes the port. `docker compose --profile apps down` stops it.

## Configuration

| Variable | Meaning |
|---|---|
| `APP_SECRET` | Symfony's secret |
| `DATABASE_URL` | Access's PostgreSQL database, e.g. `pgsql://archim:archim@postgres:5432/archim_access` |
| `DATABASE_SERVER_VERSION` | its PostgreSQL version, `18` unless given |
| `AMQP_DSN` | the broker, e.g. `amqp://archim:archim@rabbitmq:5672/%2f` |
| `ACCESS_ISSUER` | the OpenID Connect issuer Access trusts, as its tokens name it (`iss`); its keys are found by discovery there |
| `ACCESS_ACTIVATE_ON_SIGN_IN` | whether its subjects are active at their first sign-in, `false` unless given |
| `ACCESS_AUDIENCE` | the audience of Access's tokens, `archim-access` unless given |

The service name over the Distributed Bus is `access`. The app trusts one issuer; trusting several is a list in
`config/packages/archim.php` (`archim_access.trusted_issuers`, and the firewall's `issuers` and `discovery.base_uri`).

## Processes

One image (`Dockerfile`, built from the root of the repository) runs every process, one per container, chosen by the
command:

| Command | Process |
|---|---|
| none | the HTTP API: FrankenPHP in classic mode on port `8080`, `/access/v1`, `/health`, `/ready` |
| `bin/console doctrine:migrations:migrate --no-interaction` then `bin/console ecotone:migration:database:setup --initialize=true` | the migrations, once per deployment, before the other processes start |
| `bin/console ecotone:run access` | the Distributed Bus consumer: Party's public events and the permission catalogues of the deployments |
| `bin/console ecotone:run access.party_events` | records the parties Party registered |
| `bin/console ecotone:run access.provider_directory` | calls the providers' directories after a committed change |
| `bin/console ecotone:run archim.public_events` | forwards the outbox of public events to the broker |
| `bin/console ecotone:run archim.republication` | forwards the re-publication of Access's history to a new consumer |

`compose.yaml` at the root runs them as `access-migrate`, `access-api`, `access-commands`, `access-party-events`,
`access-provider-directory`, `access-public-events` and `access-republication`, behind the profile `apps`.

## Dependencies

The `archim/*` packages come from `path` repositories (`../*`, copied, each mapped to `0.1.x-dev`); the lock is this
package's own. After changing the `composer.json` of a package Access requires, refresh it:

```sh
composer update 'archim/*' -d packages/access-app
```

`composer app-locks` at the root checks every app's lock that way, refreshing a stale one; CI fails when the lock is
stale.

## Tests

`tests/smoke.sh` builds the image, starts every process next to Keycloak and checks:

- the migrations run to the end, and again, and create Ecotone's tables;
- `/health` and `/ready` answer;
- `GET /access/v1/me` refuses a request without a token, and registers the subject of a token Keycloak issued to a user
  made for the run (so its sign-in is a first one on any database), its keys found by discovery;
- the public event of the registration reaches the broker;
- every consumer keeps running.

CI runs it whenever the app, its bundle or what its image is built from changes. Access's API is tested by the
bundle's Behat scenarios.
