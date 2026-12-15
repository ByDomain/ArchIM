# archim/crm-app

The runtime package of CRM ([ADR 0016](../../docs/adr/0016-runtime-packages.md),
[ADR 0024](../../docs/adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)): a Symfony kernel enabling
`archim/runtime-symfony-bundle`, `archim/security-symfony-bundle` and `archim/crm-symfony-bundle`, configured from
the environment, and the image running every process of CRM. It holds no code but its kernel, and is never
published.

CRM's API is behind the `api` firewall ([ADR 0007](../../docs/adr/0007-authentication-with-symfony-security.md),
[ADR 0017](../../docs/adr/0017-access-module.md)): every request carries an access token of `CRM_ISSUER` for the
audience `CRM_AUDIENCE`, its keys found by discovery; what the caller may do comes from its account in Access, as
CRM knows it from Access's public events. Its permissions reach Access through its catalogue, sent at every deploy.

CRM knows the parties Party registers: Party's public events reach it over the Distributed Bus, and a deployment
made after Party's gets its history re-published, every public event of Party's it listens to (below): the
registrations of people and organizations, and the erasures of personal data. A lead converted into a new party, and
an opportunity won, are commands to Party over the Distributed Bus, sent to the service `party`; Party answers to the
service `crm`.

The sales pipeline is the customer's: its stages, in order, each with the probability of winning from it, written in
`config/packages/archim.php` (`archim_crm.pipeline`, see the bundle's README). None is written: without one, no
opportunity opens. For example:

```php
$container->extension('archim_crm', ['pipeline' => [
    ['name' => 'qualification', 'probability' => 10],
    ['name' => 'proposal', 'probability' => 30],
    ['name' => 'negotiation', 'probability' => 60],
    ['name' => 'commitment', 'probability' => 90],
]]);
```

## Running it

From the root of the repository:

```sh
docker compose --profile apps up -d --build
curl http://localhost:55086/ready
# Access's and Party's histories, for a CRM deployed after them (ADR 0010)
docker compose --profile apps run --rm --no-deps access-migrate bin/console archim:republish crm \
    public.access.account_registered public.access.account_activated public.access.account_suspended \
    public.access.account_linked_to_party public.access.role_defined public.access.role_permissions_changed \
    public.access.role_removed public.access.role_granted public.access.role_revoked
docker compose --profile apps run --rm --no-deps party-migrate bin/console archim:republish crm \
    public.party.person_registered public.party.organization_registered public.party.personal_data_erased
# a token of the realm's first administrator
token=$(curl -fsS -d grant_type=password -d client_id=archim-test \
    -d username=anna@example.com -d password=anna-password \
    http://localhost:55480/realms/archim/protocol/openid-connect/token | sed -n 's/.*"access_token":"\([^"]*\)".*/\1/p')
curl http://localhost:55086/crm/v1/leads -H "Authorization: Bearer $token"
```

`ARCHIM_CRM_PORT` changes the port. `docker compose --profile apps down` stops it.

Keycloak imports the realm (`docker/keycloak`) only when its container is created: on a stack started before the realm
had the audience `archim-crm`, every request answers `401` until `docker compose up -d --force-recreate keycloak`.

## Configuration

| Variable | Meaning |
|---|---|
| `APP_SECRET` | Symfony's secret |
| `DATABASE_URL` | CRM's PostgreSQL database, e.g. `pgsql://archim:archim@postgres:5432/archim_crm` |
| `DATABASE_SERVER_VERSION` | its PostgreSQL version, `18` unless given |
| `AMQP_DSN` | the broker, e.g. `amqp://archim:archim@rabbitmq:5672/%2f` |
| `CRM_ISSUER` | the OpenID Connect issuer whose tokens the API accepts, as they name it (`iss`), e.g. `https://id.example.com/realms/archim`; its keys are found by discovery |
| `CRM_DISCOVERY` | where the issuer's discovery document is fetched, when the processes reach the provider at another address than the issuer its tokens name (`compose.yaml`: Keycloak inside the network); `CRM_ISSUER` unless given |
| `CRM_AUDIENCE` | the audience of its tokens, `archim-crm` unless given |

The service name over the Distributed Bus is `crm`.

## Processes

One image (`Dockerfile`, built from the root of the repository) runs every process, one per container, chosen by the
command:

| Command | Process |
|---|---|
| none | the HTTP API: FrankenPHP in classic mode on port `8080`, `/crm/v1`, `/health`, `/ready` |
| `bin/console doctrine:migrations:migrate --no-interaction`, `bin/console ecotone:migration:database:setup --initialize=true`, then `bin/console archim:security:publish-catalogues` | the migrations and the step of every deploy (the permission catalogue, in the outbox for Access), once per deployment, before the other processes start |
| `bin/console ecotone:run crm` | the Distributed Bus consumer: Party's public events and its answers to CRM's commands, and the histories re-published to it |
| `bin/console ecotone:run crm.party_events` | projects Party's public events: the parties CRM knows; an erasure forgets a person's key |
| `bin/console ecotone:run crm.party_commands` | forwards CRM's commands to Party (a lead's party registered, a client role added) once their change committed, retried while the broker is down |
| `bin/console ecotone:run archim.public_events` | forwards the outbox of public events to the broker |
| `bin/console ecotone:run archim.republication` | forwards the re-publication of CRM's history to a new consumer |
| `bin/console ecotone:run security.access_events` | projects Access's public events: the accounts, roles and grants of the API's callers |
| `bin/console ecotone:run security.catalogues` | forwards the permission catalogue to Access, retried until Access can be reached |

`compose.yaml` at the root runs them as `crm-migrate`, `crm-api`, `crm-commands`, `crm-party-events`,
`crm-party-commands`, `crm-public-events`, `crm-republication`, `crm-access-events` and `crm-catalogues`, behind the
profile `apps`.

## Dependencies

The `archim/*` packages come from `path` repositories (`../*`, copied, each mapped to `0.1.x-dev`); the lock is this
package's own. After changing the `composer.json` of a package CRM requires, refresh it:

```sh
composer update 'archim/*' -d packages/crm-app
```

`composer app-locks` at the root checks every app's lock that way, refreshing a stale one; CI fails when the lock is
stale.

## Tests

`tests/smoke.sh` starts Access and Party, then builds the image and starts every process of CRM as a module deployed
after them. Since the image ships no pipeline, CRM's processes run on the smoke test's image (`tests/smoke/`): CRM's,
with a pipeline added. It checks:

- the migrations and the deploy step run to the end, and again, and create Ecotone's tables;
- `/health` and `/ready` answer, and a request without an access token is refused (`401`);
- with Access's history re-published to it and its catalogue forwarded to Access, the first administrator of Access
  is let in with a token Keycloak issued;
- an organization registered before the deployment is unknown (`422`) until Party re-publishes its history to it; then
  an opportunity with it opens in a stage of the smoke test's pipeline, and CRM's public events reach the broker;
- a lead qualified and converted is registered in Party as a person, CRM's command and Party's answer going through
  the broker; its opportunity won makes the person a client in Party;
- Party's erasure of the person reaches CRM, which forgets the opportunity's title;
- every consumer keeps running.

CI runs it whenever the app, its bundle, the apps it runs next to or what its image is built from changes. CRM's
API is tested by the bundle's Behat scenarios.
