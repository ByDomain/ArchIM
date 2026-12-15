# Using a module

For an application that installs an ArchIM module package (`archim/party`, `archim/product`,
`archim/product-attribution`, `archim/catalog`, `archim/crm`, `archim/ordering`, `archim/access`) and runs it.
A Symfony application installs the module's bundle (`archim/<module>-symfony-bundle`, [ADR
0024](../adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)), which wires everything below, as
ArchIM's own runtime packages (`packages/<module>-app`) do ([with Symfony](#with-symfony),
[into an existing Symfony application](#into-an-existing-symfony-application)). Without Symfony, the integration test
bootstrap of each module (`packages/<module>/tests/Infrastructure/<Module>Database.php`) is the complete, working
example of everything below.

The rules behind it are in [module conventions](../knowledge-base/engineering/module-conventions.md); what each
module does is on its card in the [target model](../knowledge-base/target-model/README.md#contexts). Running it,
once installed: [deploying a module](./deploying-a-module.md).

## What a module package is

- A library: the model, its published language (identifiers, commands, queries, gateways, public events), its read
  models and its adapters for PostgreSQL and Ecotone. No HTTP API, no framework kernel, no migration runner.
- Deployed on its own, with a database of its own. A module never shares tables, streams or classes with another
  module: it talks to other deployments only through messages (public events and Distributed Bus commands) and,
  later, HTTP.
- Its messages are described by JSON Schemas in its contract package (`archim/<module>-contract`,
  [ADR 0013](../adr/0013-message-contracts-in-packages-of-their-own.md)), which only tests require.

## Requirements

- PHP 8.5, with the extensions each package's `composer.json` names (`ext-sodium` where personal data is sealed,
  `ext-bcmath` for `archim/common`).
- PostgreSQL: the event store (`ecotone/pdo-event-sourcing`), read models, the outbox and the dead letter. ArchIM is
  tested on PostgreSQL 18.
- RabbitMQ for messages between deployments: Ecotone's Distributed Bus over AMQP. The application requires
  `ecotone/amqp` and an AMQP transport (ArchIM's tests use `enqueue/amqp-ext`), since only Party and Ordering use AMQP
  in their own code. A module used alone, without other deployments, still needs the outbox, so a broker that receives
  its public events.
- Ecotone 1.328 (from 1.328.3), free features only ([ADR 0002](../adr/0002-ecotone-open-source-first.md)), with
  its Symfony bundle (`ecotone/symfony-bundle`, required by the application) or Ecotone Lite.

## With Symfony

Symfony 7.4 or 8. Enable, in this order, `FrameworkBundle`, `SecurityBundle`, `DoctrineBundle`,
`DoctrineMigrationsBundle` (to run the modules' migrations), `EcotoneSymfonyBundle`,
`ArchIM\RuntimeSymfonyBundle\ArchIMRuntimeBundle` and `ArchIM\SecuritySymfonyBundle\ArchIMSecurityBundle` (once per
kernel), and the bundle of each module the kernel runs, for example `ArchIM\PartySymfonyBundle\ArchIMPartyBundle`.

```yaml
doctrine:
    dbal:
        url: '%env(DATABASE_URL)%'        # the kernel's connection: event store, outbox, read models
archim_runtime:
    service_name: party                  # the kernel's address on the Distributed Bus
    connection: default                  # the Doctrine connection of the event store and the outbox
    amqp_dsn: '%env(AMQP_DSN)%'
    module_addresses:                    # modules this kernel sends to, when not reached at their own name
        party: master_data
archim_party:
    ports:                               # service id of a port => the application's service implementing it
        ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy: App\Party\OneAddressPerType
```

```yaml
# config/routes.yaml
archim_runtime:
    resource: '@ArchIMRuntimeBundle/config/routes.php'   # GET /health, GET /ready
archim_party:
    resource: '@ArchIMPartyBundle/config/routes.php'     # Party's HTTP API, /party/v1
```

- The runtime bundle configures the kernel's Ecotone (service name, `DbalConfiguration` with a transaction on the
  command bus, `EventSourcingConfiguration`, the Distributed Bus over AMQP, the default error channel), Messaging and
  the shared converters, and offers `archim:republish <consumer> <public names…>`.
- A module's bundle registers the module's classes as services, each of its ports with the module's default unless
  `ports` names the application's own, its channels, its Doctrine migrations and its history to re-publish. Its keys
  of personal data are its own service (`party.personal_data_keys`).
- The application's own Ecotone code is scanned from the namespaces it adds to `ecotone.namespaces`; it shares the
  kernel's service name, connection and outbox with the modules.
- A module's HTTP API (`/<module>/v1`, described by `api/openapi.yaml` in its contract package) answers its errors as
  `application/problem+json`, also when no route under its prefix matched or not with that method; the application's
  own routes and paths keep the kernel's error handling. A module's bundle registers its prefix
  (`archim_runtime.api_prefixes`); one the application adds there is answered the same way. `/health` answers while
  the kernel serves requests, `/ready` only while its database and broker can be reached.
- A module's API is authorised by the security bundle
  ([ADR 0007](../adr/0007-authentication-with-symfony-security.md), [ADR 0017](../adr/0017-access-module.md)):
  the application puts a stateless `api` firewall over the module's prefix, with the `oidc` token handler of its
  issuer and the module's audience (`archim-<module>`), the bundle's user provider and its answers as problems, as the
  security bundle's README shows; `access_control` requires an authenticated caller, strategy `unanimous`. The
  module's bundle checks its permissions with `#[IsGranted]` and provides its permission catalogue.
- On every deployment, after the migrations: `archim:security:publish-catalogues` (the modules' catalogues, in the
  outbox for Access); its consumers `security.access_events` (Access's public events, for the callers) and
  `security.catalogues` (forwarding the catalogues). A kernel deployed after Access gets Access's history with
  `archim:republish <its service name> public.access.…` run in Access's deployment.
- On every deployment, before the kernel handles anything: `doctrine:migrations:migrate` (the modules' tables) and
  `ecotone:migration:database:setup --initialize=true` (the kernel's Ecotone tables; the option needs its value: a
  bare `--initialize` creates nothing). Then run the consumers
  (`ecotone:run <channel>`), as below.

## Into an existing Symfony application

A module's bundle runs next to the application's own code, in its kernel; the application keeps its routes, its
firewalls and its database for its own tables.

1. Require the module's bundle: `composer require archim/crm-symfony-bundle`. It brings the runtime's and the
   security bundle, Ecotone and the AMQP transport; each `archim/*` package names the PHP extensions it needs.
2. Enable the bundles in the order of [with Symfony](#with-symfony), after the application's own Doctrine and
   security bundles; `ArchIMRuntimeBundle` and `ArchIMSecurityBundle` once, whatever the number of modules.
3. **The kernel's connection.** The event store, the outbox and the modules' tables are on the Doctrine connection
   `archim_runtime.connection`, `default` unless given. Their tables are named by their module (`crm_…`) or by
   Ecotone (`enqueue`, `event_streams`, …), so they can live in the application's database. The modules' migrations
   join the application's in DoctrineMigrationsBundle, which runs them all on its one connection: to keep ArchIM in a
   database of its own, name a second connection for both `archim_runtime.connection` and
   `doctrine_migrations.connection`, and keep the application's own migrations apart from that configuration.

   ```yaml
   doctrine:
       dbal:
           default_connection: default
           connections:
               default: { url: '%env(DATABASE_URL)%' }          # the application's own tables
               archim: { url: '%env(ARCHIM_DATABASE_URL)%' }    # the modules', the event store, the outbox
   doctrine_migrations:
       connection: archim
   archim_runtime:
       service_name: sales
       connection: archim
       amqp_dsn: '%env(AMQP_DSN)%'
   ```

4. **The service name** is the kernel's address on the Distributed Bus, the same for every module it runs. A kernel
   running a module under another name than the module's own (`sales` for CRM above) tells the deployments that send
   to it: they map the module to that name in their `archim_runtime.module_addresses`.
5. **The addresses of other modules.** A module that sends to another (CRM to Party, a reply to an orderer) sends to
   that module's own name unless `archim_runtime.module_addresses` maps it to the service name of the deployment
   running it:

   ```yaml
   archim_runtime:
       module_addresses:
           party: master_data          # Party runs in the deployment named master_data
   ```

6. **The firewall.** Put a stateless `api` firewall over the module's prefix, before the application's own firewalls
   whose patterns would match it, with the `oidc` token handler of the issuer your users sign in at and the module's
   audience; the user provider, entry point, access denied and failure handlers are the security bundle's. A kernel
   with several modules has one firewall per prefix, each with its module's audience. The security bundle's README
   has the whole configuration, and every app's `config/packages/archim.php` is one.
7. **Routes.** Import the runtime's routes (`/health`, `/ready`) and each module's
   (`@ArchIM<Module>Bundle/config/routes.php`). The module's errors are answered as `application/problem+json`; the
   application's own keep its error handling.
8. **Ports.** A module's port the application implements (a policy, the sales pipeline, a local fulfiller) is its
   service, named under `archim_<module>.ports`. The bundle's README lists the ports.
9. **The application's own Ecotone code** joins the kernel's: add its namespaces to `ecotone.namespaces`. It shares
   the service name, the connection and the outbox, so its public events are forwarded with the modules'.

Then deploy it as any module: [deploying a module](./deploying-a-module.md).

## Wiring Ecotone

Without Symfony (Ecotone Lite), or to see what the bundles do:

1. **Service name** (`ServiceConfiguration::withServiceName()`): by default the module's name (`party`, `product`,
   `product_attribution`, `catalog`, `crm`, `ordering`), its `<Module>Assembly::name()`. Other deployments send their
   commands to it under that name. A kernel running several modules has one service name; the modules that send
   commands or reply addresses then take each module's address from `ModuleAddresses` (`archim/messaging`).
2. **Ecotone packages**: DBAL, event sourcing and asynchronous messaging. `DbalConfiguration` with
   `withTransactionOnCommandBus(true)`, and `EventSourcingConfiguration`.
3. **Messaging** (`archim/messaging`):
   - `OutboxConfig`: the transactional [outbox](../knowledge-base/engineering/outbox.md) of public events and of
     re-publication;
   - `ErrorHandlingConfig` with `ErrorHandlingConfig::withDefaultErrorChannel()`: retries, then the dead letter.

   Both are `#[ServiceContext]` classes, so the Symfony bundle loads them with the namespace. With Ecotone Lite, add
   their `extensionObjects()`.
4. **The module's channels**: `<Module>Config::extensionObjects()` in its `Infrastructure\Config` namespace, which
   documents each channel.
5. **Distributed Bus over AMQP**: `AmqpDistributedBusConfiguration::createPublisher()` and `createConsumer()`, with an
   `AmqpConnectionFactory`.
6. **Classes and services**: the module's namespace `ArchIM\<Module>` and `ArchIM\Messaging`. Also
   register:
   - `JsonArrayConverter` (`archim/common`), so that a JSON payload from another deployment reaches its handler as an
     array;
   - `RepublishedPublicEventReceiver` (`archim/messaging`) in a module that follows another module's public events,
     so that the owner's history re-published to it reaches the same handlers
     ([ADR 0010](../adr/0010-initial-state-of-a-new-consumer-of-public-events.md)).
7. **What the module asks of the application**: the `DbalConnectionFactory`, the `DistributedBus`, the
   `RepublishableHistories` of the owners in the kernel, and the module's own ports, for example its policies or its
   pipeline. The module's assembly (`Infrastructure\<Module>Assembly`, a `ModuleAssembly`) lists its ports with their
   defaults, its channels, its migration and its history.

## Database

- Ecotone defines the tables of the event store, of the DBAL channels (`enqueue`), of deduplication and of the dead
  letter. They belong to the kernel, not to a module: create them on every deployment with
  `ecotone:migration:database:setup --initialize=true` rather than lazily in a first transaction
  ([outbox](../knowledge-base/engineering/outbox.md), "Tables";
  [ADR 0024](../adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)).
- A projection creates its tables when it is initialised. Tables read before any projection ran, and tables that
  belong to no projection (keys of personal data, records of another module's events) are created by the module's
  migration: the statements of its assembly's `schemaSql()`, which its bundle's first Doctrine migration and the test
  bootstrap's `migrate()` run. They are idempotent, and a
  change of such a table is one more idempotent statement (`ALTER TABLE … ADD COLUMN IF NOT EXISTS`) in the same list,
  so running them on every deployment is safe. In a bundle the change also gets a Doctrine migration of its own,
  since the first one has already run where the module is deployed.

## Processes

Next to its API, a deployment runs one consumer per channel (`ecotone:run <channel>`):

- `archim.public_events`, which forwards the outbox of public events to the broker, and `archim.republication`,
  which forwards a re-publication, where a module of the kernel has a history to re-publish (all but Ordering);
- the channels of `<Module>Config`, for example `crm.party_events` or `catalog.product_events`;
- `<channel>_dbal` for each durable channel of the module (`OutboxConfig::durable()`);
- the Distributed Bus consumer of the service;
- `security.access_events` and `security.catalogues`, the security bundle's.

Each app's README lists the processes of its module; [deploying a module](./deploying-a-module.md) tells in which
order they start.

Forwarding retries until the broker is back and never loses a message. Monitoring and the dead letter are described
in [outbox](../knowledge-base/engineering/outbox.md#operations).

## Working with other modules

- **Following public events**: subscribe by name, map the payload into your own classes, and check your mapping
  against the owner's contract package in tests
  ([public events](../knowledge-base/engineering/public-events.md#consuming)).
- **Starting with existing data**: a consumer deployed later receives the owner's history through re-publication
  ([ADR 0010](../adr/0010-initial-state-of-a-new-consumer-of-public-events.md)).
- **Asking another module to act**: a Distributed Bus command with a reply address, as Ordering
  ([ADR 0006](../adr/0006-ordering-across-deployments.md)) and Party
  ([ADR 0012](../adr/0012-party-accepts-commands-over-the-distributed-bus.md)) accept them.
- **Personal data**: a module keeps it sealed with a key per party and erases it by forgetting the key. A consumer of
  `public.party.personal_data_erased` erases its own copy
  ([ADR 0008](../adr/0008-erasure-of-personal-data-by-crypto-shredding.md),
  [ADR 0011](../adr/0011-personal-data-in-crm-by-crypto-shredding.md)).
- **Time**: every moment the module takes or gives is in UTC
  ([timestamps](../knowledge-base/engineering/timestamps.md)).
