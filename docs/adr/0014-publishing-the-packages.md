# 0014. Publishing the packages

- Status: Accepted
- Date: 2026-12-03

## Context

Every library in `packages/` is meant to be installed on its own: a module (Party, Product, Catalog, CRM, Ordering),
its contract package ([ADR 0013](./0013-message-contracts-in-packages-of-their-own.md)) and the libraries every module
uses (`common`, `messaging`, `personal-data`). Composer installs packages from Packagist, and Packagist reads each one
from a repository of its own, with the package's `composer.json` and `README.md` at its root. The monorepo
([ADR 0001](./0001-monorepo-with-separately-deployable-modules.md)) has neither: the packages were named
`bydomain/archim-<package>` in the namespace `ByDomain\ArchIM`, had no README, and four of them had no description.

## Options

1. **Split repositories published on Packagist**: each library is split from the monorepo into a read-only
   repository on every push and tag, and Packagist publishes it from there.
2. **The monorepo as a Composer repository** (`"type": "vcs"` with a path per package): no Packagist, every user
   configures the repository by hand.
3. **One package with every module**: against deployment per module
   ([ADR 0004](./0004-deployment-unit-per-module.md)).

## Decision

Option 1.

- Package names use the vendor `archim`: `archim/party`, `archim/party-contract`, `archim/common`, …. The root
  `composer.json` stays `bydomain/archim` (`"type": "project"`) and is not published. PHP namespaces start with
  `ArchIM\` (`ArchIM\Party`, `ArchIM\Contract\Party`, `ArchIM\Messaging`, and `ArchIM\` for `archim/common`).
- Each library is split into `github.com/ByDomain/archim-<package>` by `.github/workflows/split.yml`, on every push to
  `master` and on every tag `v*`. The workflow reads the packages from `packages/`, so a new package is split without
  changing it. Runtime packages (`packages/*-app`) are never split.
- The split runs once the repository variable `SPLIT_ENABLED` is `true`: the target repositories, the secret
  `SPLIT_TOKEN` with write access to them, and the packages on Packagist are set up outside the repository.
  `SPLIT_TOKEN` is a fine-grained token limited to the `archim-*` repositories, kept as a secret of the environment
  `split`, which admits only `master` and tags `v*`. The split action is pinned to a commit, and the workflow's own
  token can only read the monorepo.
- Every package has a `README.md`. For a module, the README describes the business scope and links to the
  documentation: the context card, the guide to [using a module](../knowledge-base/engineering/using-a-module.md) and
  the contract package. For a contract or a library, the README describes what it gives and how it is used. Technical
  requirements are not repeated there: the package's `composer.json` states them. Links are absolute
  (`github.com/ByDomain/ArchIM`), because they are read on Packagist and in the split repositories.
- Every `composer.json` has a `description`, the licence `Apache-2.0`, the `homepage` and `support` of the monorepo, and
  every package has the licence's text in `LICENSE`. Tests and PHPUnit configuration are left out of the archives
  (`.gitattributes`, `export-ignore`).
- The test helpers modules share (`FlowTestSupportMother`, `JsonSchemaContract`) are a library of their own,
  `archim/testing`, required by the modules in `require-dev` and used by no library code.
- All packages share one version and are tagged together (`bin/monorepo-builder release`), as before.

## Consequences

- A package installed from Packagist brings only what its `composer.json` declares. This is what ADR 0013 and the
  package boundaries (`phparkitect.php`) prepared.
- A package's tests need only what its `composer.json` declares: the test helpers modules share are published as
  `archim/testing` and required in `require-dev`, since Composer never installs another package's `autoload-dev`.
- Issues and pull requests belong to the monorepo. The split repositories are read-only, and a change made there is
  overwritten by the next split.
- Renaming packages and namespaces touches every file, but nothing stored depends on them: every event-sourced
  aggregate has an `#[AggregateType]`, events are stored under their `#[NamedEvent]` names, and nothing is deployed
  yet.

## Next evolution step

- Runtime packages (`*-app`) are published as container images, not on Packagist
  ([roadmap](../knowledge-base/target-model/roadmap.md#runtime-and-deployment)).
