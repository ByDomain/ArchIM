# 0016. Runtime packages

- Status: Accepted
- Date: 2026-12-03

## Context

Every module is a library published on Packagist ([ADR 0014](./0014-publishing-the-packages.md)). Running one needs
an application around it: a kernel, configuration per environment, a database schema, an HTTP API and the processes
that forward the outbox and consume messages. [ADR 0004](./0004-deployment-unit-per-module.md) decided where it lives
(`packages/<module>-app`, one image per module) and left open how an image resolves the local packages it requires.
[ADR 0015](./0015-tests-on-the-lowest-and-highest-dependencies.md) took the lock file out of the repository and noted
that each runtime package, being an application, keeps its own.

Today a module's schema comes from its test bootstrap (`tests/Infrastructure/<Module>Database.php`, `schemaSql()` and
`migrate()`) and from Ecotone at runtime; no module has an HTTP API.

## Options

1. **The app requires its packages from Packagist**: an image builds from released versions only, so a change in a
   module cannot run before it is tagged.
2. **The app requires its packages through Composer `path` repositories** pointing at `packages/`, with its own
   `composer.lock`: one change runs end to end before a release, and the image installs exactly what the app needs.
3. **The image is built from the root `composer.json`**: no lock per app, but every image carries every module's
   dependencies.

The web server serving the HTTP API is a separate choice:

- **FrankenPHP**: Caddy with PHP built in, one process, in classic mode (a fresh PHP state per request) or worker mode
  (a long-running application); HTTP/2 and HTTP/3; supported by the Symfony Runtime component.
- **nginx with PHP-FPM**: the most mature and best-known pair, fresh state per request, but two processes: a second
  container next to the API or a process supervisor in the image, and two configurations to keep.
- **RoadRunner or Swoole**: long-running workers only, faster than per-request execution, but the state of Ecotone and
  DBAL outlives a request from the first deployment on; Swoole also needs a non-standard extension and suits blocking
  I/O (DBAL, AMQP) badly.

## Decision

Option 2. It answers what [ADR 0004](./0004-deployment-unit-per-module.md) left to verify, and amends its consequence on
merging and its rule that an image is built only when something it contains changed: every build produces every image,
so that images of one version always come from one commit ([ADR
0020](./0020-deployments-composed-of-chosen-modules.md)).

(Amended by [ADR 0024](./0024-symfony-bundles-between-modules-and-runtime-packages.md): the HTTP API, the
migrations and the Behat scenarios move to the module's Symfony bundle (`packages/<module>-symfony-bundle`), which a
runtime package enables; the runtime package keeps the kernel, the configuration, the firewall, the image, the
processes and the lock described below.)

- A **runtime package** is `packages/<name>-app` (`archim/<name>-app`, `"type": "project"`): one per module, and the
  demo of [ADR 0019](./0019-user-interfaces-on-the-modules-apis.md) (since phase 11f, part 1, `demo-app` in the
  repository's root, [ADR 0028](./0028-examples-of-deployments.md)). It holds no domain logic. A module's app requires
  its module, `archim/messaging` and what the runtime needs (Symfony, `ecotone/symfony-bundle`, the AMQP transport,
  the security bundle of [ADR 0007](./0007-authentication-with-symfony-security.md)). It is never split nor published
  on Packagist.
- **Local packages**: the app declares `path` repositories for the `archim/*` packages (copied, not symlinked, so that
  an image holds real files) and gives each of them a version in the repository's `versions` option (`"archim/common":
  "0.1.x-dev"`), because the packages require each other as `^0.1` and a version guessed from git (`dev-master`, a
  branch name) satisfies none of them. The app sets `minimum-stability: dev` with `prefer-stable: true`, so only the
  `archim/*` packages resolve as development versions. The map moves to the next line (`0.2.x-dev`) with the release
  that raises the packages' constraints on each other.
- **Its own lock**: every app keeps a `composer.lock`, the only lock files in the repository. The lock records the
  path packages as well; when a package's `composer.json` changes, `composer update 'archim/*'` in the app refreshes
  it, and CI fails when that update would change the lock.
- **Apart from the libraries' tooling**: the apps are excluded from `monorepo-builder` (`packageDirectoriesExcludes`),
  so they add nothing to the root `composer.json` and its `replace`; [ADR
  0015](./0015-tests-on-the-lowest-and-highest-dependencies.md)'s lowest and highest sets stay those of the libraries,
  and an app is tested on its own lock only, which ADR 0015 already foresaw. CI installs an app with `composer install`
  in its directory. The dependency check (`composer dependencies`, run against the app's own `vendor/` for an app) and
  `phparkitect.php` cover the apps too: an app declares what its code uses, and a module's app uses no other module.
- **Kernel**: Symfony with the Ecotone bundle. Configuration comes from environment variables (database, broker,
  issuers and audience of [ADR 0007](./0007-authentication-with-symfony-security.md)); nothing environment-specific is
  committed.
- **Schema**: Doctrine Migrations in the app. The first migration creates what the test bootstrap creates today; the
  module's tests keep their own bootstrap. Post-deploy steps (projection initialisation, re-publication) are console
  commands listed in the module's release notes.
- **HTTP API**: `/<module>/v1/…`, described by `api/openapi.yaml` in the module's contract package
  ([HTTP API changes](../knowledge-base/engineering/http-api-changes.md)); errors as `application/problem+json`; a
  public health endpoint. Controllers only send commands and queries through the module's gateways.
- **Processes**: one image runs the HTTP API, the outbox forwarder and the consumers as separate processes
  (`ecotone:run <channel>`), chosen by the command the container starts.
- **Web server**: FrankenPHP in classic mode (one request per PHP execution), so that no state of Ecotone or DBAL
  outlives a request, as with PHP-FPM, while the API's container runs a single process with no web server or supervisor
  beside it ([ADR 0020](./0020-deployments-composed-of-chosen-modules.md): one container per process). Worker mode is a
  later optimisation of the same image and server, with its own tests. The web server is a detail of the image: the API
  contract does not depend on it, so nginx with PHP-FPM remains the fallback, changing the image and the chart only, if
  FrankenPHP cannot serve a deployment. The first app (`party-app`) verifies that a FrankenPHP image with the PHP
  version ArchIM requires (8.5) and the extensions the app and its packages declare (among them `gmp`, `pdo_pgsql` and
  `amqp`) is available.
- **Image**: built in CI from the monorepo and pushed to the GitHub Container Registry (`ghcr.io`): every app's image on
  every build from `master` and at every release, whether its contents changed or not. `compose.yaml` runs the apps
  locally next to PostgreSQL, RabbitMQ and an OpenID Connect provider. How a release publishes the images and a
  customer's deployment combines them is [ADR 0020](./0020-deployments-composed-of-chosen-modules.md).
- **Tests**: the app's functional tests are Behat scenarios (`features/`, `--strict`) through the kernel, with
  responses validated against the OpenAPI definition; they run in CI on the versions of the app's lock.

## Consequences

- A change in a module and its app is tested and runnable before any release; an app's lock records the versions an
  image was built with, so images are reproducible.
- An app's lock pins the third-party versions; the `archim/*` packages it records always come from the working tree.
- The schema exists twice until the test bootstraps can run the app's migrations: a changed table needs a migration
  and the same change in the bootstrap, checked by an integration test in the app (a module never depends on its app)
  that compares both. (Resolved by [ADR 0024](./0024-symfony-bundles-between-modules-and-runtime-packages.md): the
  first migration runs the statements of the module's assembly, which the test bootstrap runs too.)
- Party is the first app ([roadmap](../knowledge-base/target-model/roadmap.md#phase-11--runtime)); the
  others follow its pattern.

## Next evolution step

- FrankenPHP worker mode, once the apps are known to keep no state between requests.
- Deployment to a staging environment, and the end-to-end check of the roadmap.
