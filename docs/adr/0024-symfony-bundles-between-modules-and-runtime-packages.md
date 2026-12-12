# 0024. Symfony bundles between the modules and their runtime packages

- Status: Accepted
- Date: 2026-12-09

## Context

Every module is a library with no framework kernel, HTTP API or migration runner ([ADR
0014](./0014-publishing-the-packages.md), [using a module](../knowledge-base/engineering/using-a-module.md)). [ADR
0016](./0016-runtime-packages.md) put everything a running module needs around it into its runtime package
(`packages/<module>-app`): the Symfony kernel, the configuration, the migrations, the HTTP API, the firewall and the
processes. A runtime package is a project, never published, so only ArchIM's own images can run a module with its API;
an application that wants a module has to rebuild all of it from the documentation.

How a module is wired today exists only in its integration test bootstrap
(`packages/<module>/tests/Infrastructure/<Module>Database.php` with `tests/<Module>Services.php`): the services and
their ports, the Ecotone configuration, the channels and the tables. A runtime package would be a second copy of that
knowledge, and the schema already exists twice (ADR 0016's consequences).

Two requirements come on top:

- A module installs into any Symfony application, not only into ArchIM's runtime packages.
- Whether modules run in kernels of their own or together in one kernel is the deployment's configuration, not code.
  Every module still runs alone ([ADR 0001](./0001-monorepo-with-separately-deployable-modules.md)); a deployment may
  also run several in one kernel.

Ecotone 1.328 sets the limits of one kernel (checked in `vendor/ecotone`):

- `ServiceConfiguration`, `DbalConfiguration` and `EventSourcingConfiguration` are unique
  (`ExtensionObjectResolver::resolveUnique()` refuses a second one). A kernel has one service name and one event store,
  on the one connection `EventSourcingConfiguration` names. `DbalConfiguration` and the DBAL channels can name other
  connections, but the outbox is atomic with a module's events only on the event store's connection.
- The Distributed Bus consumer listens on `distributed_<service name>`, and `DistributedMessageHandler` refuses a
  command or a message whose target service is not the kernel's service name.
- Stream tables are named by a hash of the stream name (`'_' . sha1($streamName)` in Prooph's PostgreSQL strategies),
  so modules sharing an event store share a table only if they use the same stream name.

## Options

1. **Keep ADR 0016**: everything around a module in its runtime package. Simple, but a module runs only in ArchIM's
   images, and running several modules in one kernel means writing a new app.
2. **A Symfony bundle per module** between the module and its runtime package: the bundle wires the module into any
   kernel, the runtime package only runs it.
3. **One Symfony bundle for all modules**: one package to install, but it requires every module and their dependencies,
   and an application installing one module carries all of them.

Where the wiring of a module is described:

- **in the bundle only**, with a test comparing it to the test bootstrap: two copies, compared by a brittle list;
- **in the module**, framework neutral, used by the test bootstrap and by the bundle: one copy, also usable without
  Symfony (Ecotone Lite).

## Decision

Option 2, with the wiring described in the module.

**The module describes its own assembly.** A framework-neutral class in the module's `Infrastructure/` lists what a
deployment of the module needs: its services and the default implementations of its ports, its Ecotone extension
objects (its channels), its service name and the statements of its migration (`schemaSql()`). The integration test
bootstrap and the bundle both use it; `tests/<Module>Services.php` stays for the in-memory model tests.

**A bundle per module**: `packages/<module>-symfony-bundle` (`archim/<module>-symfony-bundle`, `"type":
"symfony-bundle"`, namespace `ArchIM\<Module>SymfonyBundle`, configuration key `archim_<module>`). It is a library:
split, published and tested like the others. It holds:

- the bundle's configuration: the module's ports, its parameters and the addresses of the modules it sends commands
  to;
- the module's services, registered from its assembly, and its Ecotone extension objects;
- the Doctrine Migrations of the module, the first of which runs its `schemaSql()`, so that the schema has one source;
- the HTTP API (`/<module>/v1/…`): controllers that send commands and queries through the module's gateways, routes
  the application imports, rights checked with `#[IsGranted]` and decided by the module's voters;
- the module's permission catalogue and the console commands of its post-deploy steps.

**Shared bundles**, so that what is the same for every module is written once:

- `packages/runtime-symfony-bundle` (`archim/runtime-symfony-bundle`): the configuration of the kernel's Ecotone,
  which is unique per kernel (service name, DBAL connection, event sourcing, the Distributed Bus over AMQP), Messaging
  (outbox, re-publication, error handling, `JsonArrayConverter`), `application/problem+json` errors, the health and
  readiness endpoints.
- `packages/security-symfony-bundle` (`archim/security-symfony-bundle`): a module's side of Access ([ADR
  0017](./0017-access-module.md)): the module's projection of Access's public events, the user provider reading it,
  the `401` and `403` handlers, the base of the voters, and sending the module's permission catalogue to Access. It
  maps Access's events and the catalogue command in an anti-corruption layer of its own, like every consumer, and
  requires `access-contract` only in `require-dev`, for its contract tests ([ADR
  0013](./0013-message-contracts-in-packages-of-their-own.md)); never `archim/access`. (Amended by [ADR
  0027](./0027-one-projection-of-access-per-kernel.md): the projection is the kernel's, one for all the modules it
  runs, in the bundle's own tables.)

Access is a module like the others: `access-symfony-bundle` is its bundle. The split may change once the first
bundles exist.

**Topology is configuration.** A bundle works the same whether its kernel runs one module or several:

- The database connection belongs to the kernel, configured in the runtime bundle; a module bundle has no connection
  of its own. Modules with databases of their own run in kernels of their own; modules in one kernel share its
  database, since their events, outbox and read models must commit together on the event store's connection. Nothing
  is refused: the configuration cannot express what the kernel's single event store does not do.
- The address a module is reached at over the Distributed Bus comes from configuration, by default the module's name
  (`party`). In a kernel running several modules, each of them is reached at the kernel's service name. Senders,
  replies (`ReplyTo`) and re-publication use the configured addresses.
- What a kernel holds once per module carries the module's identity: services with a module-specific id (personal data
  keys, the history to re-publish) and the re-publication of each owner's history to each consumer.
- Table and projection names keep the module's prefix; stream names stay unique across modules.
- ArchIM's own images stay one per runtime package, so one module per kernel ([ADR
  0020](./0020-deployments-composed-of-chosen-modules.md)). Several modules in one kernel are proven by scenarios on a
  test kernel (phase 11d) and left to the applications that install the bundles.

**The runtime package runs the bundle**: `packages/<module>-app` holds the kernel, the bundles it enables, the
configuration read from the environment, the firewall (`security.yaml` of [ADR
0007](./0007-authentication-with-symfony-security.md)), the routes it imports, the image and its processes, and its
lock ([ADR 0016](./0016-runtime-packages.md)). It holds no other PHP code than its kernel.

**The firewall is the application's.** A bundle does not prepend Symfony Security's configuration: an application that
installs it has firewalls of its own. The bundle gives the parts (user provider, handlers, voters), and the runtime
package and the guide for other applications configure the firewall over the module's prefix.

**Tests**:

- A bundle's functional tests are its Behat scenarios on a test kernel of its own (`tests/`), as ADR 0016 described them
  for the runtime package: through the kernel, validated against the module's `api/openapi.yaml` in its contract
  package, with tokens of `ArchIM\Testing\Token\TestIssuer`.
- A runtime package keeps smoke tests: the kernel boots from the environment, migrations run to the end, the health
  endpoint answers, the image starts.
- Bundles are libraries, so they are in `monorepo-builder`, the root `replace` and the lowest and highest sets of [ADR
  0015](./0015-tests-on-the-lowest-and-highest-dependencies.md). They support Symfony `^7.4 || ^8.0` (7.4 is supported
  until 2028); the lowest set runs them on 7.4.
- `phparkitect.php`: a module bundle uses its module, `common`, `messaging` and the shared bundles, never another
  module; the shared bundles use no module; a runtime package uses its bundle and its module.

## Consequences

- A module installs into any Symfony application with its API, its migrations and its security parts; ArchIM's runtime
  packages are one such application.
- The wiring of a module has one source, used by its tests and its bundle, and so has its schema: the comparison of
  the bootstrap and the migrations that ADR 0016 foresaw is no longer needed.
- Several modules in one kernel and one module per kernel are both configurations of the same packages. In one kernel
  the modules share one database, as the kernel has one event store and the outbox commits with it.
- An application that installs a module bundle and uses Ecotone for its own code shares the kernel's service name,
  connection and outbox with the module.
- Nine more split repositories (seven module bundles and two shared bundles, then one per new module), each created
  before the push that adds it ([ADR 0014](./0014-publishing-the-packages.md)).
- Code that depends on Ecotone's configuration API stays in the runtime bundle and the modules' assemblies, so that a
  later Ecotone upgrade changes few places.
- Amends [ADR 0004](./0004-deployment-unit-per-module.md) (what a runtime package holds),
  [ADR 0016](./0016-runtime-packages.md) (the HTTP API, migrations and Behat scenarios move to the bundle; the runtime
  package keeps the kernel, configuration, image, processes and lock) and
  [ADR 0007](./0007-authentication-with-symfony-security.md) (the parts of authentication come from the shared
  security bundle; the firewall is configured by the application).

## Next evolution step

Prove the topology with scenarios on one kernel running several modules once a second bundle exists (phase 11d):
Party, Product and Product attribution together, with a command over the Distributed Bus and the re-publication to a
consumer. (Amended by [ADR 0028](./0028-examples-of-deployments.md): proven by `packages/monolith-example`.) Other
frameworks can wire a module from the same assembly when a deployment asks for one.
