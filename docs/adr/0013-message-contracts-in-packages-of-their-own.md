# 0013. Message contracts in packages of their own

- Status: Accepted
- Date: 2026-12-02

## Context

A module talks to another deployment only through its messages: public events over the outbox
([ADR 0003](./0003-integration-through-public-events-over-amqp-with-outbox.md)), commands and replies over the
Distributed Bus ([ADR 0006](./0006-ordering-across-deployments.md), [ADR 0012](./0012-party-accepts-commands-over-the-distributed-bus.md))
and, once the runtime packages exist, HTTP ([ADR 0004](./0004-deployment-unit-per-module.md)). A module's library code
never uses another module (`phparkitect.php`). A consumer subscribes by name and maps the payload into its own classes
([public events](../knowledge-base/engineering/public-events.md#consuming)). CRM, for example, keeps its own `PartyId`
and sends Party's commands as JSON.

What two modules share is therefore not code but the contract on the wire: the JSON Schemas the owner keeps in its
package (`PublishedLanguage/PublicEvent/schema/`, `PublishedLanguage/Distributed/schema/`, `PublishedLanguage/schema/`).
Consumers' contract and integration tests read those schemas through relative paths into the owner's source
(`__DIR__ . '/../../../party/src/PublishedLanguage/…'`), in Product, Catalog and CRM. This dependency appears nowhere
except in those paths:

- no `composer.json` declares it, so a package split into a repository of its own cannot run its consumer tests;
- the CI path filters repeat it by hand, and already miss a case: CRM's tests read Party's `Distributed/schema/`, but a
  change there does not run them;
- the version of the contract a consumer was checked against is not recorded anywhere.

A module's `PublishedLanguage` namespace mixes two things:

- the module's API in its own process: gateways (`PersonGateway` with `#[DbalTransaction]`), commands, queries and
  identifiers, used by its `*-app` and its tests;
- the contract on the wire: the names and payloads of the messages, described by the schemas.

Only the second one is used by other modules.

## Options

1. **Keep it as it is**: relative paths into the owner's source, and CI filters kept by hand.
2. **The published language as PHP packages of its own** (`<module>-published-language`): a consumer requires the
   owner's classes (identifiers, commands, public events) and deserialises messages into them.
3. **Contract packages without code** (`<module>-contract`): the schemas of a module's messages (and later its HTTP
   API description) moved out of the module into a package of their own. Consumers require it for their tests only.
4. **One contracts package for every module.**

## Decision

Option 3.

- Each module that publishes or accepts messages from other deployments gets a package `packages/<module>-contract`
  (`archim/<module>-contract` since [ADR 0014](./0014-publishing-the-packages.md), `"type": "library"`): Party,
  Ordering, Product, Catalog and CRM.
- The package holds the module's JSON Schemas, with their `examples` and shared definitions:
  - `schema/public-event/` for public events;
  - `schema/distributed/` for commands and replies over the Distributed Bus.

  The schema files and their `$id` stay as they are. Once the module has an HTTP API, its OpenAPI description also
  goes into this package.
- The only PHP in the package is one class with the directories as constants, for example
  `ArchIM\Contract\Party\PartyContract::PUBLIC_EVENTS`. Tests find the schemas through autoloading, both in
  the monorepo and in a package split into a repository of its own. The package has no other code and no dependencies.
- The owner and its consumers both require the contract package in `require-dev`, since only tests read the schemas.
  The owner checks against it what it sends and accepts. A consumer checks against it what it reads and sends. A
  consumer's `composer.json` therefore names every contract it is checked against, with a version.
- PHP classes of the published language stay in the module: identifiers, commands, gateways and public event classes.
  A consumer still maps payloads into its own classes in its anticorruption layer.
- `phparkitect.php`: no library code uses a contract package, and a contract package uses nothing. A module's tests
  may use another module's contract package, and no other code of that module.
- CI path filters list a consumer's contract dependencies (`packages/party-contract/**`) instead of directories inside
  another module.

Option 2 is rejected:
- It adds code dependencies between modules deployed separately: a change to a class would force consumers to update
  even when the JSON did not change.
- The consumer would conform to the owner's types instead of translating them, which reverses the consumer's own
  identifiers of [ADR 0005](./0005-product-references-parties.md).
- Most of the published language (gateways, in-process commands) means nothing in another deployment.

Option 4 is rejected: a module's contract is owned and versioned by its module, and a consumer would declare a
dependency on contracts it does not read.

## Consequences

- Dependencies between modules become visible in `composer.json` (`require-dev`) and in CI, and a split package's
  tests need only what its `composer.json` declares: the test helpers are a package of their own, `archim/testing`
  ([ADR 0014](./0014-publishing-the-packages.md)).
- A schema change is a change of the contract package. The rules for changing it stay those of
  [public events](../knowledge-base/engineering/public-events.md): additions are compatible, and a breaking change is a
  new name. A consumer's tests run on every change of a contract it requires.
- Nothing changes at runtime: no deployment reads schemas, and no module gains a dependency in `require`.
- Five more packages, each with its `composer.json` and its paths in the CI filters of the modules that require it.
  They hold only files and have no tests or suite of their own: their schemas are checked by the owner's contract
  tests.

## Implementation

Phase 5 of the [roadmap](../knowledge-base/target-model/roadmap.md#phase-5--contract-packages), done:

- The schemas are moved with `git mv`, so their history follows them.
- Every relative path to a schema is replaced by a contract constant.
- Ordering's `PublishedLanguage/schema/` becomes `schema/distributed/`.
- `phparkitect.php` and its comment are updated, and so are the CI path filters. A module's tests no longer
  use another module's published language: the exception for it is removed.
- These documents are updated: [public events](../knowledge-base/engineering/public-events.md),
  [module conventions](../knowledge-base/engineering/module-conventions.md) and the implementation notes of ADR 0012.

## Next evolution step

- `$id`s that follow the directories of a contract package (`…/schema/party/distributed/…`), so that a schema can
  refer to a definition in the other directory. Party's distributed schemas could then refer to `role` and `dateTime`
  instead of copying them (ADR 0012).
- The OpenAPI description of each `*-app` HTTP API goes into the contract package, together with contract tests on the
  consumer's side.
- Schemas published under their `$id` (`https://archim.bydomain/schema/…`), when a consumer outside the monorepo
  needs them.
