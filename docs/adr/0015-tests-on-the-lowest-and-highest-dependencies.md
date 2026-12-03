# 0015. Tests on the lowest and highest dependencies, without a lock file

- Status: Accepted
- Date: 2026-12-03

## Context

Every library in `packages/` is published on Packagist ([ADR 0014](./0014-publishing-the-packages.md)). An application
that installs one resolves its dependencies from the package's `composer.json`, never from the lock file of this
repository. A lock file kept here tests one set of versions: those that happened to be locked. It does not show whether
a lower bound in `composer.json` is true. Before this decision, the packages that use DBAL (`doctrine/dbal`) did not
require it; the lowest versions the `composer.json` files allow brought DBAL 3, on which Product's code fails.

Supported PHP versions change over time as well: a PHP version that is no longer maintained is not supported.

## Options

1. **A lock file in the repository**: reproducible builds, one set of versions tested.
2. **No lock file; tests on the lowest and the highest versions** the `composer.json` files allow, for every supported
   PHP version.
3. **A lock file plus a scheduled job on the lowest and highest versions**: reproducible pull requests, the bounds
   checked apart from them.

## Decision

Option 2.

- `composer.lock` is not kept in the repository (`.gitignore`). A developer's local lock is their own.
- CI runs the tests of every changed package and the integration group on two sets of dependencies:
  - `lowest` (`composer update --prefer-lowest`);
  - `highest` (`composer update`);

  for every supported PHP version (the `php` axis of the matrix). `prefer-stable` is set in the root `composer.json`.
  The static checks (`monorepo-builder validate`, PHPStan, PHP CS Fixer, phparkitect, `composer audit`,
  `composer dependencies`) run once, on the highest dependencies and the newest supported PHP version.
- A package declares every library its code and its tests use directly, with the lowest version that works, so that
  the lowest set is the one an application can really get: in `require` what its code uses, never only in
  `require-dev`; in `require-dev` what only its tests use; nothing it does not use. `composer dependencies`
  (`composer-dependency-analyser.php`, with composer-dependency-analyser) checks it for third-party libraries and PHP
  extensions; `phparkitect.php` checks it for the `archim/*` packages, which the analyser cannot see in the monorepo.
  Both run in CI.
- When a PHP version is no longer maintained, `php` is raised in every `composer.json` and the version leaves the
  matrix; a new PHP version enters the matrix when the dependencies support it.

## Consequences

- A wrong lower bound fails CI on the `lowest` jobs. The first run found three:
  - DBAL: `doctrine/dbal: ^4.0` is now required by every package whose code uses it;
  - Ecotone: before 1.328.3, `#[DbalTransaction]` gets no connection in the modules' integration tests, so every
    `ecotone/*` requirement is `^1.328.3`;
  - `beberlei/assert` before 3.3.2 passes `null` to `mb_strpos()`, deprecated in PHP 8.5, so it is required as
    `^3.3.2`.
- The first check found libraries the packages used without declaring them, as they came through Ecotone
  (`ecotone/ecotone`, `ecotone/enqueue`, `queue-interop/queue-interop`, `ecotone/amqp` in Party and Ordering,
  `beberlei/assert` in Party, PHPUnit and AMQP transports in tests, `ext-bcmath`, `ext-filter`, `ext-mbstring`), and
  declarations nothing used: `ecotone/symfony-bundle` in the modules, `ext-sodium` in Party (which `archim/personal-data`
  requires), `ecotone/amqp` and `ramsey/uuid` in Messaging's `require` (only its tests use them), and a Symfony test case
  in Party that booted no kernel. An application now requires `ecotone/symfony-bundle` and its AMQP transport itself
  ([using a module](../knowledge-base/engineering/using-a-module.md)).
- The lowest set is resolved for the whole repository, so it is the highest of the lower bounds of all packages. A
  lower bound of one package can still hide behind a higher one of another.
- A new release of a dependency or of a tool (PHPStan, PHP CS Fixer) can fail CI with no change in the repository.
  That is a signal to adapt the code or the constraint, not to pin the tool.
- Builds are not reproducible from the repository alone. The runtime packages (`*-app`,
  [ADR 0004](./0004-deployment-unit-per-module.md)) are applications: each will keep its own lock file for its image.
- Twice the test jobs per supported PHP version; the integration group takes about 18 minutes per run.

## Next evolution step

- Each package installed on its own (with `path` repositories for the `archim/*` packages), so that the `lowest` set is
  that of the package alone. Possible since the test helpers became `archim/testing`; a package's `phpunit.xml.dist`
  then needs its own bootstrap path; the analyser would then see the `archim/*` packages as well.
