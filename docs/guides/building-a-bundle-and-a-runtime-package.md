# Building a module's bundle and runtime package

A module of ArchIM reaches an application through two packages: its Symfony bundle, a library any kernel installs,
and its runtime package, the application that deploys the module on its own
([ADR 0024](../adr/0024-symfony-bundles-between-modules-and-runtime-packages.md),
[ADR 0016](../adr/0016-runtime-packages.md)). This guide is the list of what each of them holds and of what the
repository registers for them, in the order they are made. The rules are in the
[module conventions](../knowledge-base/engineering/module-conventions.md#deployment-unit); Ordering is the example
followed here (`packages/ordering-symfony-bundle`, `packages/ordering-app`), the most recent and the smallest.

A bundle comes after its module has an assembly (`Infrastructure\<Module>Assembly`): its namespaces, its ports with
their defaults, its channels, its migration statements and its history. The bundle wires what the assembly lists and
adds the HTTP API; it never repeats the module's wiring.

## The bundle

`packages/<module>-symfony-bundle`, namespace `ArchIM\<Module>SymfonyBundle`, a library like the others: split to
`archim-<module>-symfony-bundle` and published ([ADR 0014](../adr/0014-publishing-the-packages.md)). Its repository
is created before the first split, with an empty initial commit.

### Its files

- `composer.json`: the module, `archim/runtime-symfony-bundle`, `archim/security-symfony-bundle` and the Symfony and
  Doctrine packages it uses, Symfony `^7.4 || ^8.0`; `LICENSE`, `.gitattributes` leaving tests out of its archives,
  `phpunit.xml.dist`, and `behat.dist.php` once it has an HTTP API.
- `README.md`: what the bundle gives (the HTTP API, the permissions, the ports, the consumers), its configuration and
  the kernel it requires; links are absolute, since the README is read in the split repository.
- `src/ArchIM<Module>Bundle.php`, an `AbstractBundle` with the configuration key `archim_<module>`:
  - `prependExtension()`: refuses a kernel without `ArchIMSecurityBundle`; prepends the assembly's namespaces and the
    bundle's `Ecotone` namespace to `ecotone.namespaces`, the API's prefix to `archim_runtime.api_prefixes`, and the
    bundle's `Migrations` to `doctrine_migrations.migrations_paths` when the kernel has DoctrineMigrationsBundle;
  - `configure()`: the module's configuration, at least `ports` (a port's service id to the application's service);
  - `loadExtension()`: the module's classes as autowired services, `ConnectionFactory` bound to the kernel's
    `DbalConnectionFactory`; each port of the assembly under its id, as the application's alias or the assembly's
    default; the history tagged `archim.republishable_history` where the module has one; the permission catalogue
    tagged `PermissionCatalogue::TAG`; the controllers tagged `controller.service_arguments`. A port the module does
    not have is refused with the ports it has.
- `src/Ecotone/<Module>Context.php`: the assembly's extension objects (`#[ServiceContext]`), so that the module's
  channels exist in the kernel.
- `src/Migrations/Version<moment>.php`: the first migration runs the assembly's `schemaSql()`; a later change of
  those tables is one more idempotent statement there and a migration of its own.
- `src/Security/<Module>Permissions.php`: the catalogue ([adding a permission](./adding-a-permission-and-a-voter.md)).
- `src/Http/`: `<Module>Routes` (the prefix `/<module>/v1`), the controllers, and the mapping of the module's read
  models to the published shapes, by hand; `config/routes.php` imports the controllers with `HttpApi::DEFAULTS`.
  The definition of the API is `api/openapi.yaml` in the module's contract package, named by a constant of its
  contract class ([HTTP API changes](../knowledge-base/engineering/http-api-changes.md)).

### Its tests

- `tests/App/<Module>Kernel.php`: an application installing the bundle, on the integration tests' database, with
  the runtime's and the module's routes imported as an application imports them; its project root is
  `InstalledPackagesRoot`, and every kernel compiles its own container.
- `tests/App/AccessKnows.php`: the callers of the tests, as Access's public events published into the kernel tell of
  them, so that the API is called with accounts the security bundle projected.
- `tests/ArchIM<Module>BundleTest.php`: the container: the ports as the module's defaults or the application's
  aliases, a port the module lacks refused, the history the kernel re-publishes, the module's channels and its
  service name, its catalogue among the kernel's, its API's errors as problems, a kernel without the security bundle
  refused.
- `tests/<Module>BundleIntegrationTest.php` (group `integration`): the migrations, the catalogue reaching the
  outbox of catalogues, a change through the kernel reaching the read model and the outbox.
- `tests/Http/<Module>ApiDefinitionTest.php`: the OpenAPI definition speaks as the module does: its closed lists are
  the module's values, and the shapes it shares with the public events are theirs, so that the two never tell a
  client different things.
- `tests/Security/<Module>PermissionsTest.php`: the catalogue's permissions, roles and kinds of resource.
- `features/*.feature` with `tests/Behat/BehatKernel.php` and `tests/Behat/<Module>ApiContext.php`: the HTTP API as a
  client sees it, on a database of its own emptied before every scenario; `authorisation.feature` covers a missing
  and an invalid token, an account not known yet, a suspended account, each role, and one outline giving every
  operation its own permission.

### Registered in the repository

- The root `composer.json`: `autoload` and `autoload-dev` of the namespace, and `replace` with `self.version`.
- `phpunit.xml.dist`: a suite of the bundle's tests, and its `src/` in the source.
- `phpstan.neon.dist`: the bundle's `src/` and `config/`.
- `.github/workflows/ci.yml`: a filter for the bundle in `changes` naming its module, the runtime and the security
  bundle by their anchors and its own path. The Behat job finds the bundle by its `behat.dist.php`. Check the
  filters with `yaml.safe_load` of the block itself: an alias must come after its anchor.
- The split workflow reads `packages/`, so it needs nothing.
- `phparkitect.php` has the module in `$modules` already; the rules of a bundle (its module, Messaging and the shared
  bundles, never another module) apply by its namespace.
- The module's card (`docs/knowledge-base/target-model/contexts/<module>.md`) and the roadmap.

## The runtime package

`packages/<module>-app`, `"type": "project"`, namespace `ArchIM\<Module>App`: no PHP code but its kernel, never split
([ADR 0004](../adr/0004-deployment-unit-per-module.md)).

### Its files

- `composer.json`: the bundle, the runtime and security bundles, the Symfony, Doctrine and Ecotone bundles and
  `symfony/runtime`, the `archim/*` packages through `path` repositories (`../*`,
  copied, each mapped to `0.1.x-dev`), and its own `composer.lock`, made with `composer update -d packages/<module>-app`
  and refreshed with `composer update 'archim/*' -d packages/<module>-app` after any change of a package's
  `composer.json` (`app-locks.sh` checks it).
- `src/Kernel.php`, `bin/console`, `public/index.php`, `config/bundles.php` (the runtime, security, Doctrine,
  DoctrineMigrations, Ecotone and the module's bundle) and `config/routes.php` (the runtime's routes and the
  module's).
- `config/packages/archim.php`: everything from the environment, documented at the top of the file: `APP_SECRET`,
  `DATABASE_URL` (`DATABASE_SERVER_VERSION`, `18` unless given), `AMQP_DSN`, `<MODULE>_ISSUER`,
  `<MODULE>_DISCOVERY` (the firewall's discovery address, the issuer unless given) and `<MODULE>_AUDIENCE`
  (`archim-<module>` unless given); `archim_runtime.service_name`, the firewall over the module's
  prefix ([using a module](./using-a-module.md#into-an-existing-symfony-application)), and the module's
  configuration.
- `Dockerfile` (built from the repository's root, one FrankenPHP image for every process) and `docker/php.ini`;
  `.gitignore` for `vendor/` and `var/`.
- `README.md`: the environment, the processes with their commands, the deploy steps, the histories the module asks
  for, owner by owner, with the public events to name, and how the smoke test runs.
- `tests/smoke.sh`: builds the image, deploys the module next to the deployments it needs (Access first), and checks
  `/ready`, a request through the API with a token of the local Keycloak, and a flow through the broker.

### Registered in the repository

- `compose.yaml`: an anchor `x-<module>-app` (profile `apps`, the image, the environment, the migrations having run),
  then `<module>-migrate` (the migrations, Ecotone's tables and the deploy step), `<module>-api` on its port and one
  service per consumer.
- `docker/postgres/init/01-module-databases.sql`: the module's database.
- `docker/keycloak/archim-realm.json`: the audience mapper `archim-<module>` on the test client
  ([configuring a provider](./configuring-an-openid-connect-provider.md)).
- `phpstan.neon.dist`: the package's `config/`, `public/` and `src/`.
- `.github/workflows/ci.yml`: a filter `<module>-app` naming the bundle's anchor, the package, `compose.yaml`,
  `.dockerignore`, `app-locks.sh`, `docker/keycloak/**`, `docker/postgres/**` and the packages of the deployments its
  smoke test runs next to.
- [Running locally](./running-locally.md): the module's port and service name.
