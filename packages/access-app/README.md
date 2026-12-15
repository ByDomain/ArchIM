# archim/access-app

The runtime package of Access ([ADR 0016](../../docs/adr/0016-runtime-packages.md),
[ADR 0024](../../docs/adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)): a Symfony kernel enabling
`archim/runtime-symfony-bundle`, Symfony Security and `archim/access-symfony-bundle`, configured from the environment,
with `archim/access-keycloak` as the directory of its issuer when that is a Keycloak, and the image running every
process of Access. It holds no code but its kernel, and is never published.

## Running it

From the root of the repository:

```sh
docker compose --profile apps up -d --build
curl http://localhost:55082/ready
```

Every request to `/access/v1` takes an access token of the trusted issuer for the audience `archim-access`: `GET
/access/v1/me` registers the caller, and the administration of accounts needs an active account holding Access's
permissions: the first administrator the deployment names holds them. In `compose.yaml` the first administrator is
`anna@example.com` of the realm, and the issuer is the Keycloak of the file, `http://localhost:55480/realms/archim`,
the address the host reaches it at; its processes fetch its keys inside the network (`ACCESS_DISCOVERY`). For
example:

```sh
token=$(curl -fsS -d grant_type=password -d client_id=archim-test \
    -d username=anna@example.com -d password=anna-password \
    http://localhost:55480/realms/archim/protocol/openid-connect/token | jq -r .access_token)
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
| `ACCESS_ISSUER` | the OpenID Connect issuer Access trusts, as its tokens name it (`iss`); its keys are found by discovery |
| `ACCESS_DISCOVERY` | where the issuer's discovery document is fetched, when the processes reach the provider at another address than the issuer its tokens name (`compose.yaml`: Keycloak inside the network); `ACCESS_ISSUER` unless given |
| `ACCESS_ACTIVATE_ON_SIGN_IN` | whether its subjects are active at their first sign-in, `false` unless given |
| `ACCESS_AUDIENCE` | the audience of Access's tokens, `archim-access` unless given |
| `ACCESS_KEYCLOAK_URL` | where Access reaches the Keycloak of `ACCESS_ISSUER` to administer its people (invitations, disabling and enabling, credentials resets), e.g. `http://keycloak:8080`; none unless given, for a provider whose people its operator manages there. The realm and public URL are those of `ACCESS_ISSUER` |
| `ACCESS_KEYCLOAK_CLIENT_ID`, `ACCESS_KEYCLOAK_CLIENT_SECRET` | the confidential client Access signs in with there: a service account holding `manage-users` and `view-users` of `realm-management` |
| `ACCESS_ADMINISTRATOR` | the subject (`sub`) at `ACCESS_ISSUER` of the first administrator, registered holding `administrator` by the deploy step when it installs Access; required by it only |
| `ACCESS_MACHINE_CLIENTS` | the machine clients the deploy step registers when it installs Access, a JSON list of `{"issuer": …, "subject": …, "roles": […], "party": …}` (roles held everywhere, party optional); none unless given |

The service name over the Distributed Bus is `access`. The app trusts one issuer; trusting several is a list in
`config/packages/archim.php` (`archim_access.trusted_issuers`, and the firewall's `issuers` and `discovery.base_uri`).

## Processes

One image (`Dockerfile`, built from the root of the repository) runs every process, one per container, chosen by the
command:

| Command | Process |
|---|---|
| none | the HTTP API: FrankenPHP in classic mode on port `8080`, `/access/v1`, `/health`, `/ready` |
| `bin/console doctrine:migrations:migrate --no-interaction` then `bin/console ecotone:migration:database:setup --initialize=true` then `bin/console archim:access:deploy` | the migrations and the deploy step, once per deployment, before the other processes start |
| `bin/console ecotone:run access` | the Distributed Bus consumer: Party's public events and the permission catalogues of the deployments |
| `bin/console ecotone:run access.party_events` | records the parties Party registered |
| `bin/console ecotone:run access.provider_directory` | calls the providers' directories after a committed change |
| `bin/console ecotone:run archim.public_events` | forwards the outbox of public events to the broker |
| `bin/console ecotone:run archim.republication` | forwards the re-publication of Access's history to a new consumer |

The deploy step replaces Access's own catalogue, which defines the shipped `administrator`, and, at the installation
only, registers the first administrator and the machine clients, active, with their roles everywhere. When Access
refuses some of it (a role no module's catalogue defines yet, a party Access does not know yet), it deploys the rest,
names each refusal and fails; running it again completes the installation. Once installed, Access does not apply the
configuration again: an account suspended or a role revoked by an administrator stays so, and an account added to the
configuration later is for an administrator to register. Only an installation from scratch, on an empty database,
applies it anew. Without a first administrator Access is not installed, as nobody could administer it afterwards.
Run the deploy step once at a time: two runs at once may refuse each other's change of an account, and a failed run is
completed by the next. A future installation wizard is to lead a first installation step by step instead.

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

- the migrations and the deploy step run to the end, and again, and create Ecotone's tables;
- `/health` and `/ready` answer;
- `GET /access/v1/me` refuses a request without a token, and registers the subject of a token Keycloak issued to a user
  made for the run (so its sign-in is a first one on any database), its keys found by discovery;
- the administration refuses that user, who holds no role;
- the first administrator the deployment names administers Access, and an invitation goes through Keycloak's directory;
- the public event of the registration reaches the broker;
- every consumer keeps running.

CI runs it whenever the app, its bundle or what its image is built from changes. Access's API is tested by the
bundle's Behat scenarios.
