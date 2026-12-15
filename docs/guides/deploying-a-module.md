# Deploying a module

Every module of ArchIM is deployed on its own ([ADR 0001](../adr/0001-monorepo-with-separately-deployable-modules.md)):
its runtime package's image, or an application that installs its bundle ([using a module](./using-a-module.md)), with
a PostgreSQL database of its own and the broker it shares with the other deployments. This guide is what an operator
does on every deployment of a module, and once when a module joins a running system. Each app's README
(`packages/<module>-app`) has the module's processes and configuration; `compose.yaml` runs them all as described
here ([running locally](./running-locally.md)).

## What a deployment needs

- **A PostgreSQL database** of its own: the module's tables, the event store, the outbox, Ecotone's channels and dead
  letter. Moments are stored in UTC ([timestamps](../knowledge-base/engineering/timestamps.md)); ArchIM is tested on
  PostgreSQL 18.
- **The broker**: RabbitMQ, shared with the deployments the module talks to. Every module publishes its public events
  there, also when no other deployment listens yet.
- **An OpenID Connect provider** whose access tokens the module's API accepts: its issuer, as the tokens name it
  (`iss`), and the module's audience, `archim-<module>` unless configured. The provider issues tokens for that
  audience; the module finds the provider's keys by discovery.
- **Access**, deployed before the module: what a caller may do comes from its account in Access, and the module's
  permissions reach Access through its catalogue. Access itself needs only the provider.
- **Its configuration from the environment**: `APP_SECRET`, `DATABASE_URL`, `AMQP_DSN`, `<MODULE>_ISSUER` and
  `<MODULE>_AUDIENCE`, and `<MODULE>_DISCOVERY` where the deployment reaches the provider at another address than its
  issuer ([configuring a provider](./configuring-an-openid-connect-provider.md#the-realm)); Access takes more (its first administrator, its machine clients, its provider directory: its
  README).

## On every deployment

Before the processes of the new version start, once per deployment, run in one container of the new image:

1. `bin/console doctrine:migrations:migrate --no-interaction`: the module's tables and the runtime's
   (`archim_installations`). The modules' migrations are idempotent, so a deployment that has run them before runs
   them again safely.
2. `bin/console ecotone:migration:database:setup --initialize=true`: the tables of Ecotone (the event store, the DBAL
   channels, deduplication, the dead letter). The option needs its value: a bare `--initialize` creates nothing.
3. The deploy step:
   - for every module but Access, `bin/console archim:security:publish-catalogues`: the module's permission catalogue,
     in the outbox for Access, which forwards it once Access can be reached;
   - for Access, `bin/console archim:access:deploy`: Access's own catalogue and, at its installation only, its first
     administrator and machine clients ([ADR 0026](../adr/0026-installation-owned-by-the-runtime.md)). When Access
     refuses part of it, the step names each refusal and fails; running it again completes the installation.

Then start the processes, one per container, from the same image:

- the API (the image's default command), behind a load balancer that checks `/ready`: it answers `200` only while the
  database and the broker can be reached; `/health` answers while the kernel serves requests;
- every consumer of the module, `bin/console ecotone:run <consumer>`, as its README lists them: the Distributed Bus
  consumer at the module's service name, the module's channels, the outbox forwarders, `security.access_events` and
  `security.catalogues`. A consumer that stops is restarted: forwarding retries until the broker is back and loses
  no message, and a message that keeps failing ends in the dead letter
  ([outbox](../knowledge-base/engineering/outbox.md#operations)).

A new version is deployed the same way: the migrations and the deploy step of the new image first, then its
processes replace the old ones.

## When a module joins a running system

A module learns of other modules' data only from their public events. One deployed after them has missed the events
published before its queue existed, so each owner it follows re-publishes its history to it
([ADR 0010](../adr/0010-initial-state-of-a-new-consumer-of-public-events.md)), once, after the module's processes run.

### Histories

In the owner's deployment, with the owner's image:

```sh
bin/console archim:republish <the new module's service name> <the public events it follows…>
```

| The new module | Asks for the history of | Service name |
|---|---|---|
| Party | Access | `party` |
| Product | Access | `product` |
| Product attribution | Access, Party, Product | `product_attribution` |
| Catalog | Access, Party, Product, Product attribution | `catalog` |
| CRM | Access, Party | `crm` |
| Ordering | Access | `ordering` |

The public events to name are in the "Running it" section of the new module's app README, owner by owner. Until a
history arrives, the module refuses what needs it: a caller Access has not told it of is answered `403`
(`account-not-known`), an opportunity with a party CRM does not know `422`. Re-publication can be repeated: a
consumer ignores the events it already has.

Ordering re-publishes no history of its own: its public events start work in the fulfillers of other deployments,
which take the orders confirmed from then on. Access re-publishes to every module, since every module authorises its
callers from Access's events. Access itself follows Party's public events (the parties its accounts act for), but,
deployed before every other module, its queue exists before Party publishes anything, so it needs no history.

### Its name on the Distributed Bus

A module runs at its own service name unless its kernel is given another (`archim_runtime.service_name`, for example a
kernel running several modules). The deployments that send to it (CRM's commands to Party, a fulfiller's reports to
Ordering, the histories above) then map it to that name in `archim_runtime.module_addresses`, and the histories are
re-published to that name.

### Its audience at the provider

The provider has to issue tokens for the new module's audience: in Keycloak, an audience mapper on the clients that
call the module (the realm of `docker/keycloak` has one per module on its test client). A token without the audience
is answered `401`.

## Checking a deployment

- `/ready` answers `200`.
- The migrations' container exited `0`, and `ecotone:migration:database:setup` without `--initialize` reports every
  table of Ecotone created.
- Every consumer is running, and the broker's queue of the module's service (`distributed_<service name>`) is consumed.
- Access lists the module's catalogue once it was forwarded (`GET /access/v1/catalogues`, for a caller holding
  `access.manage_accounts` or `access.grant`).

Each app's smoke test (`packages/<module>-app/tests/smoke.sh`) runs these checks, and a flow through the broker, on a
local stack.
