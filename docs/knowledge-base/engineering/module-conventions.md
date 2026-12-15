# Module conventions

How an ArchIM module is laid out, how it talks to other modules, how it is tested and how it becomes a separately
deployable unit. The reasons are in the [ADRs](../../adr/README.md); the order in which modules are built is in the
[roadmap](../target-model/roadmap.md).

## Repository

- One GitHub repository, managed as a monorepo with `symplify/monorepo-builder` (`monorepo-builder.php`). Every module
  is a library package in `packages/<module>` with its own `composer.json` (`archim/<module>`) and namespace
  `ArchIM\<Module>`, plus, once it is deployed, a Symfony bundle `packages/<module>-symfony-bundle`
  (`archim/<module>-symfony-bundle`) and a runtime package `packages/<module>-app` (`archim/<module>-app`, [ADR
  0024](../../adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)). The root `composer.json`
  (`bydomain/archim`) is the monorepo's own and is not published.
- An example of a deployment, `<topology>-example` in the repository's root ([ADR
  0028](../../adr/0028-examples-of-deployments.md)), installs several modules' bundles in one test kernel and proves
  with Behat scenarios that they run together: `monolith-example` is ArchIM deployed as a monolith. Tests only, never
  split nor published, with no PHPUnit suite; a module that gets a bundle joins it. `packages/` holds only what is
  published, the libraries and the runtime packages whose images are; examples and the demo (`demo-app`) live in the
  root beside it.
- The contract of a module's messages lives in a package of its own, `packages/<module>-contract`
  (`archim/<module>-contract`, [ADR 0013](../../adr/0013-message-contracts-in-packages-of-their-own.md)):
  the JSON Schemas of its public events (`schema/public-event/`) and of its Distributed Bus messages
  (`schema/distributed/`), later its OpenAPI definition (`api/openapi.yaml`), and one class with their directories as
  constants (`ArchIM\Contract\<Module>\<Module>Contract`). It has no other code and no dependencies, and
  no tests of its own: the owner's contract tests check it. The owner and every consumer require it in `require-dev`,
  since only tests read it: a package requires every contract its tests read, so that its tests need nothing it does
  not declare.
- An adapter of a port one module defines for an external service lives in a package of its own when it brings
  dependencies the module does not need: Access's provider directory has `packages/access-keycloak`
  (`archim/access-keycloak`, `ArchIM\AccessKeycloak`, [ADR
  0023](../../adr/0023-provider-adapters-in-packages-of-their-own.md)). It requires the module and no other; no module
  requires it; an app picks it by configuration.
- `packages/testing` (`archim/testing`, namespace `ArchIM\Testing`) holds the test helpers modules share:
  `FlowTestSupportMother` (Ecotone Lite with the shared kernel's converters), `JsonSchemaContract` (contract tests
  against JSON Schemas), `Token\TestIssuer` (access tokens signed as an OpenID Connect provider signs them, and its
  key set), `Behat\Assert` and `Behat\Schemas` (the assertions of Behat contexts, whose failures PHPUnit's own cannot
  write there). A package whose tests use them requires it in `require-dev`; no library code uses it. A test helper
  used by one package only stays in that package's `tests/`, since Composer never installs another package's
  `autoload-dev`.
- Every library is published on Packagist from a read-only repository, `github.com/ByDomain/archim-<package>`, split
  from the monorepo by `.github/workflows/split.yml` ([ADR 0014](../../adr/0014-publishing-the-packages.md)); runtime
  packages are not. So every package has a `README.md` with its scope (a module's business scope, linking to its card
  and to [using a module](../../guides/using-a-module.md); what a contract or a library gives), without the technical
  requirements its `composer.json` states; a `composer.json` with `description`, `license` (`Apache-2.0`, the text in `LICENSE`),
  `homepage` and `support`; a `.gitattributes` that leaves tests out of its archives. Links in a README are absolute,
  since it is read outside the monorepo.
- The root `composer.json` is generated from the packages (`bin/monorepo-builder merge`) and lists every package in
  `replace`. `bin/monorepo-builder validate` runs in CI and fails on diverging dependency versions.
- A package declares every library its code and its tests use directly, and nothing else: in `require` what its code
  uses (never only in `require-dev`), in `require-dev` what only its tests use, PHP extensions included. A module's
  runtime dependencies are not declared for it: Ecotone's Symfony bundle and the AMQP transport belong to the bundles
  and the application that wire the module. `composer dependencies` checks third-party libraries and extensions,
  `phparkitect.php` the `archim/*` packages
  ([ADR 0015](../../adr/0015-tests-on-the-lowest-and-highest-dependencies.md)).
- Packages are developed together and tagged together (`bin/monorepo-builder release <version>`): one version number
  for the whole repository. Deployment is per module, not per tag.
- `packages/common` is the shared kernel and stays small: generic value types (`Validity`, `Money`, `Quantity`),
  Ecotone modelling helpers and their converters. A type moves there only when it is genuinely generic and stateless,
  of use to any module, whether one or many use it today. A concept of one module's language stays in that module: the
  postal code (`ZipCode`) and the Global Location Number (`GLNAddressDetails`) are Party's addresses. Never put a
  stateful model there.
- `packages/messaging` (`ArchIM\Messaging`) is the infrastructure every module uses to talk to others: the
  `PublicEvent` contract, the transactional [outbox](./outbox.md) and its forwarder, the `public.*` headers. It
  depends on `ecotone/dbal` and `ecotone/amqp`, which is why it is not part of `common`.
- `packages/personal-data` (`ArchIM\PersonalData`) seals personal data inside a module's stored events and
  erases it by forgetting a key ([ADR 0008](../../adr/0008-erasure-of-personal-data-by-crypto-shredding.md),
  [ADR 0011](../../adr/0011-personal-data-in-crm-by-crypto-shredding.md)): `PersonalDataSeal`, `PersonalDataKeys`,
  `DbalPersonalDataKeys` (a keys table each module names in its own database) and `InMemoryPersonalDataKeys` for
  model tests. It knows no module. A module refers to its keys by a service id of its own
  (`<module>.personal_data_keys`, `#[Reference]` with the id), not by the interface, so that modules in one kernel
  keep their own keys ([ADR 0024](../../adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)).

## Inside a package

```
packages/<module>/
  composer.json
  src/
    <domain classes>               aggregates, value objects, policies (root namespace of the module)
    Event/                         private (event-sourcing) events, never referenced from outside the module
    PublishedLanguage/             what other code may use: identifiers, commands, queries, gateways,
      PublicEvent/                 public events (their JSON schemas are in packages/<module>-contract)
    ReadModel/                     the read side of the module's own API: query gateway, queries, read records
    Infrastructure/
      Converter/                   hand-written Ecotone converters of the module's types and of its event-sourcing events
      ReadModel/                   projections (ProjectionV2, synchronous) and the DBAL handlers of the queries
      PublicEvent/                 translators from private to public events
      Http/                        controllers (thin: request → command/query → response)
  tests/                           mirrors src/
```

- `PublishedLanguage/` is the module's API in its own deployment: its runtime package and its tests use it. Another
  module never references it, not even in tests: across deployments, modules know each other only through HTTP and
  messages, and a module's tests read another module's contract package and nothing else of it (`phparkitect.php`).
- `PublishedLanguage/` holds only what may be used from outside: identifiers, commands another module may send,
  queries, gateways and public events. It never references `Event/` or `Infrastructure/`; the module's
  `PublishedLanguageBoundaryTest` enforces it ([public events](./public-events.md#architecture-safeguard)).
- Gateways (`#[BusinessMethod]` interfaces) are the entry points of the application layer; HTTP controllers and ACL
  handlers call gateways, not the command bus directly. The exception is a module's own handler sending a command of
  the same module, internal or from its published language: a synchronous handler inside the transaction that is
  already open (Party's `PersonalDataEraser` sending `EraseAddresses`), or an asynchronous one inside the transaction
  of the message it handles (Product's `RelationshipsOfWithdrawnDefinitions`). An asynchronous handler that has many
  changes to make sends one message per change to its channel, so that each change has a transaction of its own.
  A gateway call does not go through the command bus, so `withTransactionOnCommandBus` does not cover it: every
  gateway interface carries `#[DbalTransaction]` (checked by the package's `PublishedLanguageBoundaryTest`), otherwise
  state and outbox rows are written in separate transactions.
- `ReadModel/` is the module's own read side: the HTTP API of the module's deployment uses it, other modules do not
  (they keep their own projections of its public events). It follows the same rule as the published language (no
  `Event/` or `Infrastructure/`). `phparkitect.php` fails when another module's library code uses the module at all,
  or its tests use anything outside `PublishedLanguage/`; the module's `ArchitectureTest` fails when another package
  subscribes to one of its private event names.
- Stored private events change through their converters (`Infrastructure/Converter/`), because Ecotone 1.328 has no
  upcasting of its own and `#[Revision]` reaches only the event's metadata, which a `#[Converter]` does not see. A
  change that adds a field keeps the `#[NamedEvent]` name: the converter reads the older shape too and fills a
  default. A change that cannot be read that way (a renamed or removed field, another meaning) is a new event with a
  new `#[NamedEvent]` name; the old class and its converter stay, and the aggregate and the projections handle both.
  "Upcaster" in these documents means such a converter reading an older shape. Every older shape keeps a fixture of its
  stored payload and a test that it still converts ([testing guidelines](./testing-guidelines.md#event-schema-compatibility)).
- Projections are `#[ProjectionV2]` with `#[FromAggregateStream]` (or `#[FromStream]` when several aggregate classes
  share a stream, as `Person` and `Organization` share `party`): synchronous, so the read model changes in the
  command's transaction, together with the events and the outbox rows. They and the query handlers build their DBAL
  connection from the very `DbalConnectionFactory` service Ecotone uses; another factory instance writes outside the
  transaction. Tables are created by `#[ProjectionInitialization]` from a static `schemaSql()` (idempotent), until the
  module's bundle brings migrations.
- A table that is not a projection's (for example Party's personal data keys) is never created lazily in a command's
  transaction: PostgreSQL rolls the `CREATE TABLE` back with a rolled-back transaction. Its static `schemaSql()` runs in
  the module's migration; the integration tests run it before bootstrapping (`PartyDatabase::migrate()`). The same holds
  for a projection's table that a command reads before the projection has run (Product's relationship policies read
  the graph): the migration creates it too (`ProductDatabase::migrate()`).
- A change of a read model's table is an idempotent statement in its `schemaSql()` (`ALTER TABLE … ADD COLUMN IF NOT
  EXISTS`, as Catalog's entries took their categories in phase 3b), run by the module's migration before the first
  command; rebuilding a projection instead needs features outside the free licence.
- Work a module does after a change, outside the change's transaction (Product's clean-up of the relationships of a
  withdrawn definition), runs on an internal asynchronous DBAL channel of the module (`product.housekeeping`). The
  library only describes its channels (`ProductConfig::extensionObjects()`, the DBAL channel, and `inMemory()`); which
  one is used is configuration: the module's bundle loads the DBAL channel and its runtime package runs the consumer,
  the model tests use the in-memory queue, and the integration tests the DBAL channel, so that the messages are
  serialised as in a deployment.
- A message waiting on an internal channel that carries personal data keeps it sealed (ADR 0011): the channel stores
  it as JSON (`withDefaultConversionMediaType(MediaType::APPLICATION_JSON)`) through a media-type converter of the
  module that uses the events' own sealing converters (CRM's `PartyCommandsChannelConverter` on `crm.party_commands`).
  Ecotone's default PHP serialization of the object would store it in plain text, and Ecotone does not chain an
  event's `#[Converter]` to JSON by itself. The integration test reads the waiting row and checks the data is not in
  it.
- Another module's public events a module follows are received over the Distributed Bus, deduplicated by
  `public.eventId`, and handled on an internal DBAL channel of the receiving module, one per upstream (Product
  attribution's `product_attribution.party_events`, `KnownParties`), so that a failure is retried without blocking
  other consumers. The receiver maps the payload in an anti-corruption layer of its own (`RegisteredParty`), never
  with the owner's classes, and a consumer-side contract test reads the owner's schema examples from its contract
  package, which the receiving package requires in `require-dev`; the receiving package's CI filter includes that
  contract package.
  The runtime bundle registers `JsonArrayConverter` (`packages/common`), so that the JSON payload reaches the handler
  as an array, and `RepublishedPublicEventReceiver` (`packages/messaging`), so that the owner's history re-published to
  this deployment reaches the same handlers ([public events](./public-events.md#re-publication-to-a-new-consumer)).
- An owner of public events lists those it re-publishes to a consumer deployed later in
  `PublishedLanguage/RepublishablePublicEvents` and describes its history in `Infrastructure/PublicEvent/<Module>History`
  (streams in order, translator); its bundle registers the history for the module's re-publication and offers it as a
  post-deploy console command (ADR 0010).
- The runtime bundle loads `ArchIM\Messaging\Recoverability` and sets the default error channel
  (`ecotone.defaultErrorChannel: errorChannel`); without it a failing asynchronous message is resent for ever, with no
  delay and no dead letter ([outbox](./outbox.md#guarantees)).
- In-memory model tests resolve the module's classes without the read side (`PartyServices::modelClasses()`), since
  projections and query handlers need PostgreSQL; the read side is tested on PostgreSQL in the `integration` group.

## Deployment unit

- Each module can be deployed on its own: its HTTP API, its outbox forwarder, its consumers and its projections run from
  one container image built for that module. A deployment may also run several modules in one kernel; which modules
  share a kernel is configuration, never code ([ADR
  0024](../../adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)).
- The database connection belongs to the kernel. Modules in kernels of their own have databases of their own (or at
  least their own PostgreSQL schema and credentials), each with its event store, `enqueue` and `ecotone_deduplication`
  tables; modules in one kernel share its database. No module reads another module's tables or streams, whichever
  database they are in: table and projection names carry the module's prefix, and stream names are unique across
  modules.
- A module's assembly (its services, ports, channels, service name and migration statements) is described by a
  framework-neutral class in its `Infrastructure/`, used by its integration test bootstrap and by its bundle.
- The module's Symfony bundle (`packages/<module>-symfony-bundle`, namespace `ArchIM\<Module>SymfonyBundle`, a library
  split and published like the others) wires the module into any kernel: configuration, services, Doctrine Migrations,
  the HTTP API, voters, the permission catalogue and post-deploy commands. It may use its module, `common`, `messaging`
  and the shared bundles (`runtime-symfony-bundle`, `security-symfony-bundle`), never another module. The address of a
  module it sends commands to comes from its configuration. Bundles support Symfony `^7.4 || ^8.0`.
- Inside a module's bundle: `ArchIM<Module>Bundle` (an `AbstractBundle`, configuration key `archim_<module>`)
  prepends the module's namespaces to `ecotone.namespaces`, registers the module's classes as autowired services
  (binding `ConnectionFactory` to the kernel's `DbalConnectionFactory` and `PersonalDataKeys` to the module's own
  keys), each port of the assembly under its id with the module's default or the application's alias
  (`archim_<module>.ports`), and the module's history tagged `archim.republishable_history`; `Ecotone\<Module>Context`
  gives Ecotone the module's channels (`#[ServiceContext]`), and `Migrations\` the module's Doctrine migrations. The
  shared `runtime-symfony-bundle` holds what a kernel has once, with migrations of its own, among them when each
  module was installed (`Installations`, ADR 0026): configuration meant for a module's installation only (Access's
  first administrator) is applied by its deploy step until its row is there, never through a table of the module.
- The HTTP API of a module's bundle: controllers in `Http\` (services tagged `controller.service_arguments`) that read
  the request, call the module's gateways and map the result by hand to the published shape; routes in the bundle's
  `config/routes.php`, prefixed `/<module>/v1` and carrying `HttpApi::DEFAULTS`, imported by the application. A
  request's JSON is read with `JsonBody` and the moments in it enter in UTC; what cannot be read is a
  `MalformedRequest` (`400`), a value the module refuses throws as the module does (`422`), and a path naming nothing is
  `404`. The bundle prepends its prefix to `archim_runtime.api_prefixes`, so that the runtime bundle answers every
  error of such a route, and every error the router raises under the prefix (no route, another method), as
  `application/problem+json` ([HTTP API changes](./http-api-changes.md#errors)). "Now" is the kernel's Ecotone clock.
- A bundle's tests boot a test kernel of their own (`tests/App/`) whose project root is
  `ArchIM\Testing\Kernel\InstalledPackagesRoot`: Ecotone resolves the namespaces it scans through the root's
  Composer map, which in the monorepo also maps every package's `tests/`; the root maps them as an installing
  application sees them, plus the test kernel's own namespace. Every kernel compiles its own container, in a directory
  of its own removed when the run ends, so that no test boots a container built for another and the coverage of the
  bundle's wiring belongs to every test that boots one. Tests on PostgreSQL are in the `integration` group.
- The runtime of a module (Symfony kernel, configuration per environment, firewall, routes it imports, Dockerfile,
  process definitions) lives in a separate runtime package `packages/<module>-app` (`"type": "project"`), which requires
  the module's bundle and holds no other PHP code than its kernel
  ([ADR 0004](../../adr/0004-deployment-unit-per-module.md), [ADR 0016](../../adr/0016-runtime-packages.md)). Its
  namespace is `ArchIM\<Module>App`; it may use its bundle, its module and Messaging, never another module
  (`phparkitect.php`). It requires the `archim/*` packages through `path` repositories (`../*`, copied, each mapped to
  `0.1.x-dev`) and keeps its own `composer.lock`, whose references of those packages change only with their
  `composer.json`; it is left out of `monorepo-builder` and checked by `composer dependencies` on its own `vendor/`.
  Its configuration is read from the environment (`config/packages/`), its `Dockerfile` (built from the repository's
  root) gives one FrankenPHP image for every process: the HTTP API by default, the migrations and each consumer
  (`ecotone:run <consumer>`) by command; `compose.yaml` runs them, one container per process, behind the profile
  `apps`. Party's runtime package is the example (`packages/party-app`); what a new bundle and runtime package hold
  and register, step by step, is in [building a bundle](../../guides/building-a-bundle-and-a-runtime-package.md).

## Security

Authentication uses Symfony Security as decided in [ADR 0007](../../adr/0007-authentication-with-symfony-security.md)
and [ADR 0017](../../adr/0017-access-module.md):

- the application that runs a module's bundle configures a stateless `api` firewall over the module's prefix with the
  `access_token` authenticator and the `oidc` handler (discovery, issuers, the module's audience `archim-<module>`,
  asymmetric algorithms only); a bundle never prepends Security's configuration;
- `security-symfony-bundle`, once per kernel, gives the user provider, which loads the account and its grants from
  the kernel's projection of Access's public events (`iss`, `sub`; consumed with `ecotone:run security.access_events`),
  the handlers of `401` / `403` as `application/problem+json`, and the voter of the modules' permissions; a module's
  bundle provides its `PermissionCatalogue`, which `archim:security:publish-catalogues` puts in the kernel's outbox on
  every deploy, forwarded to Access by `ecotone:run security.catalogues` (a forwarding channel: a module may be
  deployed before Access);
- `access_control` requires authentication; rights are checked with `#[IsGranted(attribute, subject)]` on the bundle's
  controllers and decided by the module's voters, strategy `unanimous`
  ([adding a permission and a voter](../../guides/adding-a-permission-and-a-voter.md)).

## Integration

| Need | Mechanism |
|---|---|
| A user interface or an external system reads or changes a module | the module's HTTP API ([HTTP API changes](./http-api-changes.md)) |
| A module reacts to a fact of another module | public event over AMQP ([public events](./public-events.md)) through the owner's [outbox](./outbox.md) |
| A module needs data of another module to decide | its own projection of the owner's public events, or a snapshot taken at the moment of decision; never a synchronous query inside a consistency rule |
| A module asks another module to do something | the other module's HTTP API, called from an asynchronous step with a retry, or a command message the other module publishes as part of its published language (Distributed Bus `sendCommand`, JSON, for example `ordering.update_fulfillment_state`) |
| A module answers a request of another module | the requester's `ReplyTo` (`packages/messaging`), sent from a durable channel; across deployments over the Distributed Bus with `reply.target.*` headers ([ADR 0006](../../adr/0006-ordering-across-deployments.md)) |

## Ecotone licence boundary

Until the Enterprise licence is adopted ([ADR 0002](../../adr/0002-ecotone-open-source-first.md)) only Apache-2.0
features are used. In the installed Ecotone 1.328 the following raise a `LicensingException` without the licence
(checked in `vendor/ecotone`):

- Orchestrator (`#[Orchestrator]`);
- Distributed Bus with Service Map;
- asynchronous gateways, and `#[ErrorChannel]` / `#[DelayedRetry]` on gateways;
- `#[Deduplicated]` on gateways (it is free on handlers);
- `#[InstantRetry]` attribute;
- endpoint annotations inside `#[Asynchronous(asynchronousExecution: …)]`, that is `#[ErrorChannel]` or
  `#[DelayedRetry]` for one asynchronous handler (the global `ErrorHandlerConfiguration` is free);
- `#[FetchAggregate]`;
- a closure given as an expression in an attribute;
- projections v2 with partitioning, streaming, polling, rebuild/deployment features or async backfill, and
  multi-tenant connections with them; `#[ProjectionState]` in `#[ProjectionFlush]` methods; custom
  `#[StreamSource]`, `#[PartitionProvider]` and `#[StateStorage]` implementations;
- dynamic message channels;
- multi-tenant connection factory;
- batch forwarding of messages between channels;
- in `ecotone/amqp`: high-throughput publishing (batch publishing, non-blocking confirmations), AMQP stream channels
  and the `#[AmqpConsumer]` attribute.

Free and used by ArchIM: aggregates (event-sourced and state-stored), sagas, command/query/event buses, gateways,
interceptors, DBAL message channels, `CombinedMessageChannel`, `#[Deduplicated]` on handlers, dead letter, PDO event
sourcing with standard projections, synchronous global `#[ProjectionV2]` projections (no partitioning, streaming or
async backfill; Party's read models, run in the integration tests without a licence key), AMQP channels and the plain
Distributed Bus (`ecotone/amqp`; verified in the [foundation spike](./outbox.md#testing)). Re-check the list on every
Ecotone upgrade.

## Tests

Each package has its own `packages/<module>/phpunit.xml.dist` (its tests, its `src` as the coverage source) and runs in
CI on its own; the root `phpunit.xml.dist` runs every package together. A new package gets both: its own file and a
suite in the root one. A new module is also added to `$modules` in `phparkitect.php`, with the namespaces its
published language must not reach; the shared kernel and Messaging are selected there by directory, tests included.

A module's database bootstrap (`tests/Infrastructure/<Module>Database.php`) gives Ecotone the classes a deployment
finds by scanning its namespace, its private events included: an event class Ecotone has not resolved is stored under
its class name instead of its `#[NamedEvent]` name. Its integration tests check the names in the event store.

An integration bootstrap passes its extension objects through `ArchIM\Testing\ShortReceiveTimeout::of()` (Messaging's
tests through their own copy, `ArchIM\Messaging\Fixture\ShortReceiveTimeout`): Ecotone's DBAL and AMQP channels wait
up to ten seconds for a message, so every run ending when no message is left
(`ExecutionPollingMetadata::createWithFinishWhenNoMessages()`) would otherwise wait ten seconds on an empty channel.
The channel of the Distributed Bus consumer (`distributed_<service>`) is declared by Ecotone, not by an extension
object, and keeps the ten seconds; nor can a run ending when no message is left be limited in time, since
`PollingMetadata::setFinishWhenNoMessages()` sets the execution time limit to zero. A test consumes that channel with
`ArchIM\Testing\DistributedBusConsumer::drain()` (Messaging's tests with their copy in `ArchIM\Messaging\Fixture`):
runs of half a second until RabbitMQ reports the queue empty. The integration suite takes about two minutes.

Code coverage uses pcov, switched on per run, not in `phpunit.xml.dist` (a run without a coverage driver would warn,
and warnings fail the build):

- `composer test:coverage` — every package; HTML in `var/coverage/html`, Clover in `var/coverage/clover.xml`, a summary
  on the console;
- `composer test:coverage -- -c packages/<module>/phpunit.xml.dist` — one package, measured against its own code only.

pcov is limited to `packages/` (`-d pcov.directory=packages`; the setting cannot be changed from `phpunit.xml.dist`).
There is no mandatory threshold ([testing guidelines](./testing-guidelines.md)): coverage points at untested code in a
review, it does not prove a module is well tested.

| Tier | Tooling | Use for |
|---|---|---|
| Unit | `PHPUnit\Framework\TestCase` | value objects, policies, validators, calculators |
| Model, in memory | Ecotone Lite through `ArchIM\Testing\FlowTestSupportMother` (`packages/testing`) | aggregates, command and query handlers, sagas; assert on recorded events |
| Model, database | Ecotone Lite with DBAL on PostgreSQL in a container | projections, repositories, outbox, deduplication |
| Bundle | a test kernel of the bundle (`tests/App/`), each compiling its own container; the console for migrations and Ecotone's commands | configuration, services and ports in the container, Ecotone's channels and service name, migrations and a command through a gateway on PostgreSQL |
| Functional HTTP | Behat scenarios in the module's bundle (`packages/<module>-symfony-bundle/features/`, `behat.dist.php`, run with `--strict`), sending requests through a test kernel of the bundle (Symfony extension for Behat) to the module on a PostgreSQL database of their own, emptied before every scenario, with a fixed clock; every response, and every request the module accepted, validated against the module's `api/openapi.yaml` in its contract package; a CI job per bundle with scenarios; from phase 11c requests carry `Authorization: Bearer` tokens signed by `ArchIM\Testing\Token\TestIssuer` (`loginUser()` does not work with stateless firewalls) | controllers: routing, authentication (401), authorisation (403), validation, response shape |
| Example of a deployment | Behat scenarios in `packages/<topology>-example/features/` through one kernel installing several modules' bundles, on PostgreSQL and RabbitMQ, advanced by running the kernel's processes until nothing waits; run in the Behat job of CI | the modules' bundles installed together: one service name and the addresses of the modules, commands over the Distributed Bus, public events through the broker, re-publication to a module deployed later |
| Runtime package | `packages/<module>-app/tests/smoke.sh`: the image built and every process started with Docker Compose | the migrations run to the end and again and create Ecotone's tables, `/health` and `/ready`, a command and a query through the API, a public event reaching the broker through the outbox, every consumer running |
| Contract | JSON schemas of public events and the OpenAPI definition | provider side in the owner, consumer stubs validated in consumers |
| Architecture | `phparkitect.php` (phparkitect, whole repository) and reflection tests per package | dependencies between packages (bundles and runtime packages included) and inside a module, private and public events; reflection tests keep what a namespace rule cannot see (public names, aggregates applying public events, every `#[BusinessMethod]` interface in a transaction, subscriptions by name) |

Practices behind the tiers are in [testing guidelines](./testing-guidelines.md); the choice per problem class in
[testing strategy](../modeling/16-testing-strategy.md).

## Quality gates in CI (GitHub Actions)

`.github/workflows/ci.yml`. There is no lock file
([ADR 0015](../../adr/0015-tests-on-the-lowest-and-highest-dependencies.md)): the tests run on the lowest and
the highest dependencies the `composer.json` files allow (`lowest`, `highest`), for every supported PHP version; a
package requires every library its code uses, with the lowest version that works. For the whole repository, on the
highest dependencies: `monorepo-builder validate`, `phpstan`, `php-cs-fixer` (dry run, blocking), `phparkitect check`
(`composer phparkitect`, rules in `phparkitect.php`), `composer audit`, `composer dependencies`. Per changed package
(`dorny/paths-filter`; a package's suite also runs when a package it depends on changed): the package's tests with its
own `phpunit.xml.dist`, including its architecture tests, with code coverage (pcov) of that package; the coverage
summary goes to the job summary, the HTML and Clover reports and the JUnit log to the
`test-<module>-<dependencies>-php<version>` artifact. The integration group runs against PostgreSQL and RabbitMQ service
containers, and Keycloak and Mailpit started from `compose.yaml`, on both sets of dependencies, with coverage as well
(`test-integration-<dependencies>-php<version>`). The job `ci` passes when every other job passed or was not needed:
it is the one check the branch rules of `master` require, since the names of the other jobs depend on what changed.
The workflow's token only reads (`contents`, and `pull-requests` for the changed files). A runtime package runs when it,
its bundle or what its image is built from changed (`app` job): its lock must stay as `composer update 'archim/*'`
leaves it (`composer app-locks`, also run locally after changing any package's `composer.json`), and its image is
built and smoke-tested; images are not pushed until the deployment descriptions of phase 11g, when every build builds
and publishes every image ([ADR 0020](../../adr/0020-deployments-composed-of-chosen-modules.md)).

Mutation testing is not a gate: `.github/workflows/mutation.yml` runs Infection on the unit tier of every library
package nightly on `master` and on demand (`composer mutation` locally), with the score per package in the job summary
([ADR 0022](../../adr/0022-mutation-testing-with-infection.md)).
