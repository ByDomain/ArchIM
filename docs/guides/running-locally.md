# Running ArchIM locally

Every module of ArchIM runs on a laptop with Docker Compose, each in its own deployment, as it runs in production: its
own database, its own processes, and nothing but the broker and HTTP between the modules. `compose.yaml` at the root
of the repository describes it all.

## What you need

- Docker with Compose v2.
- `curl` and `jq` for the examples below.
- For running the tests outside Docker: PHP 8.5 with `amqp`, `bcmath`, `intl`, `pdo_pgsql`, `sockets` and `sodium`
  (personal data is sealed with libsodium), `pcov` for coverage and mutation testing, and Composer. Without them, the
  `php` service of `compose.yaml` (profile `php`) has them all.

## The infrastructure

```sh
docker compose up -d --wait
```

starts what every module needs, with host ports shifted so that they do not collide with other projects:

| Service | What it is | On the host |
|---|---|---|
| `postgres` | PostgreSQL 18; one database per module and `archim_test` for the integration tests, made on its first start (`docker/postgres/init`) | `localhost:55432`, user and password `archim` |
| `rabbitmq` | RabbitMQ 4: the Distributed Bus between the deployments | `localhost:55672`; the management UI at http://localhost:55673, `archim` / `archim` |
| `keycloak` | the OpenID Connect provider, with the realm `archim` imported from `docker/keycloak` | http://localhost:55480, its console `admin` / `admin` |
| `mailpit` | the mail Keycloak sends (invitations, credentials resets) | http://localhost:55025 |

`ARCHIM_DB_PORT`, `ARCHIM_AMQP_PORT`, `ARCHIM_AMQP_UI_PORT`, `ARCHIM_KEYCLOAK_PORT` and `ARCHIM_MAIL_UI_PORT` change the
ports.

The realm has a test client, `archim-test`, signing in its users with their password for the audience of every module
(`archim-<module>`), and its first user, `anna@example.com` with the password `anna-password`, whom Access makes its
first administrator.

## The modules

The runtime packages (`packages/<module>-app`) are behind the profile `apps`:

```sh
docker compose --profile apps up -d --build --wait
```

builds one image per module and starts its migrations, then its API and consumers. Each module's API is on its own
port:

| Module | API | Service name on the Distributed Bus |
|---|---|---|
| Party | http://localhost:55081/party/v1 | `party` |
| Access | http://localhost:55082/access/v1 | `access` |
| Product | http://localhost:55083/product/v1 | `product` |
| Product attribution | http://localhost:55084/product-attribution/v1 | `product_attribution` |
| Catalog | http://localhost:55085/catalog/v1 | `catalog` |
| CRM | http://localhost:55086/crm/v1 | `crm` |
| Ordering | http://localhost:55087/ordering/v1 | `ordering` |

Each also answers `/health` (the kernel serves requests) and `/ready` (its database and broker can be reached).
`ARCHIM_<MODULE>_PORT` changes the port, for example `ARCHIM_CRM_PORT`. One module, with the infrastructure it needs,
starts on its own: `docker compose --profile apps up -d --build --wait crm-api crm-commands …`, the processes of its
README.

## Signing in

Every token names one issuer, `http://localhost:55480/realms/archim`, the address at which the browser and the host
reach Keycloak, whichever address it was asked for at: Keycloak's hostname is fixed (`KC_HOSTNAME`), and the
processes, which reach it inside the network at `http://keycloak:8080`, fetch its keys there (`<MODULE>_DISCOVERY`,
the backchannel being dynamic). So a token is asked for from the host:

```sh
token=$(curl -fsS -d grant_type=password -d client_id=archim-test \
    -d username=anna@example.com -d password=anna-password \
    http://localhost:55480/realms/archim/protocol/openid-connect/token | jq -r .access_token)
curl -H "Authorization: Bearer $token" http://localhost:55082/access/v1/me
```

What a caller may do comes from its account in Access. A module learns of the accounts from Access's public events,
and a module whose queue on the broker did not exist yet when Access published them misses them: Access's history has
to be re-published to it. On a fresh stack that is every module. Run, once per module, the command in the "Running
it" section of its app's README, for example for CRM:

```sh
docker compose --profile apps run --rm --no-deps access-migrate bin/console archim:republish crm \
    public.access.account_registered public.access.account_activated public.access.account_suspended \
    public.access.account_linked_to_party public.access.role_defined public.access.role_permissions_changed \
    public.access.role_removed public.access.role_granted public.access.role_revoked
```

Until then the module answers `403` (`account-not-known`). The same goes for the other owners of history a module
follows (Party, Product, Product attribution): [deploying a module](./deploying-a-module.md#histories) lists who
re-publishes to whom.

Keycloak imports the realm only when its container is created. After a change of `docker/keycloak` (a new module's
audience, for example), a stack started before answers `401` until
`docker compose up -d --force-recreate keycloak`.

A stack started while the tokens still named `http://keycloak:8080/realms/archim` as their issuer holds Access's
accounts under that issuer, and Access sets up its first administrator at installation only: every call then answers
`403`. Recreate Keycloak, then Access's database, and start Access again, which installs itself anew:

```sh
docker compose up -d --force-recreate --wait keycloak
docker compose --profile apps stop access-api access-commands access-party-events access-provider-directory \
    access-public-events access-republication
docker compose exec postgres psql -U archim -d archim -c 'DROP DATABASE archim_access WITH (FORCE)' \
    -c 'CREATE DATABASE archim_access OWNER archim'
```

## The demo

The demo ([`demo-app`](../../demo-app/README.md),
[ADR 0019](../adr/0019-user-interfaces-on-the-modules-apis.md)) is a backend for frontend: it signs people in at
Keycloak and shows what the modules' APIs give, calling them with the person's access token, which never reaches the
browser. It is behind the profile `apps` too, next to Access and the modules whose screens are to be used: with every
module started (`docker compose --profile apps up -d --build --wait`) and Access's history re-published to them, every
screen works; a screen of a module not started says so. CRM's selling needs a sales pipeline, which CRM's image ships
none of: the demo runs CRM on its own image with one, by `demo-app/compose.yaml` over the root's. Its README lists the
screens and the commands for the modules it has screens of.

Open http://localhost:55090 and sign in as `anna@example.com` (`anna-password`). The port is fixed: the realm's client
`archim-demo` sends the browser back to that address only.

## Tests

The test suites run against the same infrastructure:

```sh
composer install
bin/phpunit                          # unit and in-memory tests
bin/phpunit --group integration      # PostgreSQL and RabbitMQ: archim_test on localhost:55432, the broker on 55672
bin/behat -c packages/crm-symfony-bundle/behat.dist.php --strict   # a module's HTTP API
packages/crm-app/tests/smoke.sh      # a module's image, deployed next to the modules it needs
demo-app/tests/smoke.sh              # the demo's image: signing in and out as a browser does
```

The demo has a `vendor/` of its own: `composer install -d demo-app`, then `demo-app/vendor/bin/phpunit -c demo-app`
and `demo-app/vendor/bin/phpstan analyse -c demo-app/phpstan.neon.dist`.

`DATABASE_DSN` and `AMQP_DSN` point the integration tests elsewhere. Without PHP on the host, run them in the `php`
service: `docker compose --profile php run --rm php bin/phpunit`.

A smoke test leaves its module's processes running. They consume the module's queue on the broker, which the
integration tests use too: stop them (`docker compose --profile apps stop <the module's processes>`) before running
the integration suite.

## Stopping

```sh
docker compose --profile apps down   # the modules and the infrastructure; the data stays in the volume
```

`docker compose down -v` also removes the volume, so every module's data; the databases are made again on the next
start.
