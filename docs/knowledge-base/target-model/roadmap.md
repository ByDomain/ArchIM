# Roadmap

The order in which ArchIM modules are built, and what "done" means for each step. The map of contexts
is in the [target model](./README.md); the rules every module follows are in
[module conventions](../engineering/module-conventions.md).

The order follows the dependency direction: generic upstreams first (Party, Product), specific modules after them
(Catalog, CRM), integration last (Syndication). Phases 3 and 4 do not depend on each other and can run in parallel
or in the order the first customer needs.

Phases 1–6 deliver the modules as libraries (`packages/<module>`): the model, its read models, its published
language and the contracts of its messages, tested in CI. Running them (the `*-app` runtime packages, HTTP APIs,
authentication, databases and deployment) is planned later, in [runtime and deployment](#runtime-and-deployment).

## Overview

| Phase | Module | Goal | Depends on |
|---|---|---|---|
| 0 | Foundations | a green pipeline and verified messaging between modules (outbox, AMQP, consumer) | — |
| 1 | Party | stable library: read models, search, contracts of its public events, erasure of personal data; the base of CRM | 0 |
| 1b | Ordering | stable library: orders coordinating fulfillment by process, with a reply to the orderer, across deployments | 0 |
| 2 | Product | persistent, versioned product definitions with composition, relationships and product–party links; the base of PIM | 0 (1 for product–party links) |
| 3 | Catalog | minimal PIM: the Catalog library over Product's and Party's public events | 2 (Party for references) |
| 4 | CRM | minimal CRM: the CRM library over Party (interactions, consents, then pipeline) | 1 |
| 5 | Contracts | the schemas of every module's messages in `<module>-contract` packages, required by the tests of their consumers | 1–4 |
| 6 | Publishing | every library ready for Packagist: `archim/*` names, `ArchIM` namespaces, READMEs, metadata, split repositories | 5 |
| 7 | Syndication | first channel connector and first import | 2, 3, 5 |
| 8 | Later | runtime and deployment (`*-app`), Assets, Pricing, Ecotone Enterprise | as needed |

## Phase 0 — Foundations

**Status: done (2026-11-25)** — the pipeline is green on `master`; the exit criteria below are met.

| Item | Status |
|---|---|
| `packages/common` as a real package; inter-package dependencies; `monorepo-builder merge` / `validate` green | ✅ |
| `quantity` types (`Unit`, `Quantity`) in `packages/common/src/Quantity` | ✅ |
| Unused code removed from `src` (operating scopes outside ArchIM's domain, gateway queries without handlers) | ✅ |
| Common and Product suites green (strict PHPUnit flags); Product fixed for Doctrine DBAL 4 | ✅ |
| PHPStan level 5 green; two real defects fixed (`TEXT` identifiers not deserialisable, optional-before-required parameters) | ✅ |
| Local environment: `compose.yaml` (PostgreSQL 18 with a database per module, RabbitMQ 4), `docker/php` image | ✅ |
| Spike: outbox atomicity, free Distributed Bus over AMQP, deduplication — `bin/phpunit --group integration` | ✅ |
| `packages/messaging`: `PublicEvent`, transactional outbox (`PublicEventOutbox`, `OutboxConfig`) replacing the spike; an event nobody subscribes to no longer blocks the outbox | ✅ |
| Party: private events moved out of the published language (`Event/`), public events and their translator, boundary test | ✅ |
| Gateways (`#[BusinessMethod]`) bypass `withTransactionOnCommandBus`: every gateway carries `#[DbalTransaction]`, enforced by the boundary tests | ✅ |
| `ReplyTo` / `ReplySender` in `packages/messaging`, also across deployments (Distributed Bus, `reply.target.*` headers) | ✅ |
| `.github/workflows/ci.yml` (GitHub Actions): validate, per-package tests by changed paths, integration job with service containers | ✅ |
| Party suite aligned with the current API (business time on commands and events, `Role` objects, in-memory event-sourced repository); all tests green (744 with Messaging and Ordering) | ✅ |
| Defects found while aligning Party: capability validity ended at the recording time instead of `validTo`; `RegisterPerson` / `RegisterCompany` defaults unusable (now `registeredAt` precedes the optional arrays) | ✅ fixed |
| Coding standard: code formatted once with `php-cs-fixer` (PER-CS); CI job blocking | ✅ |
| Authentication decision: Symfony Security, stateless `access_token` firewall with the `oidc` handler ([ADR 0007](../../adr/0007-authentication-with-symfony-security.md)) | ✅ |
| Default branch: `master` (decided 2026-11-24, matches `monorepo-builder.php`) | ✅ |


**Repository and build**

- The repository is on GitHub with `master` as the default branch (as declared in `monorepo-builder.php`); the
  workflow runs on pushes to `master`, on tags and on pull requests.
- Make every package a real package: `packages/common` has no `composer.json` and is not listed in the root
  `replace`; add it and run `bin/monorepo-builder merge` and `validate`.
- Make the suite run. Today `bin/phpunit` stops before running any test:
  - `ArchIM\EcotoneMessagingTestCase` (used by the Party projection tests) does not exist;
  - the Party projections tested in `packages/party/tests/Infrastructure/Projection/` have no sources;
  - `packages/product` uses `ArchIM\Quantity\Unit`, but there is no `quantity` package;
  - `phpunit.xml.dist` has no test suite for `packages/common`.
- Local environment: Docker Compose with PHP 8.5, PostgreSQL and RabbitMQ.

**Architecture spike** (one throw-away module or a minimal real one)

- Install `ecotone/amqp`; verify that `DistributedBus` publishing and `#[Distributed]` consumers work without the
  Enterprise licence in the installed version.
- Verify that the DBAL outbox channel and the PDO event store share one transaction ([outbox](../engineering/outbox.md#testing)).
- Decide authentication ([identity and access](./contexts/identity-and-access.md)) and record it in an ADR: done,
  [ADR 0007](../../adr/0007-authentication-with-symfony-security.md).

**CI/CD on GitHub Actions**

- Per changed package: `php-cs-fixer --dry-run`, `phpstan`, the package's tests, architecture tests. For the
  repository: `monorepo-builder validate`.

**Exit criteria**: the pipeline is green on the default branch; the integration tests prove on PostgreSQL and
RabbitMQ that a public event leaves through the outbox atomically with the state change and that a second deployment
consumes it exactly once in effect (deduplicated, idempotent).

## Phase 1 — Party

**Status: done (2026-11-26)**: the pipeline is green on `master`; the exit criteria are met
([card](./contexts/party.md)). Delivered:

- Hand-written converters of every private event; all four streams (`party`, `party_relationship`, `addresses`,
  `capabilities`) are stored in the PDO event store and read back whole on PostgreSQL.
- Synchronous projections and read models (parties with names and registered identifiers, current addresses,
  relationships), written in the command's transaction, with `PartyQueriesGateway` and database tests.
- Search by name (part of any name valid at a moment) and by registered identifier.
- JSON schemas of the 16 public events with contract tests on both sides: what Party publishes, what the outbox
  forwards, and a stand-in consumer in another deployment reading every example and the published flow.
- Erasure of personal data by crypto-shredding ([ADR 0008](../../adr/0008-erasure-of-personal-data-by-crypto-shredding.md)):
  `ErasePersonalData`, `public.party.personal_data_erased`, with no personal data in plain text in the event store.
- `ArchitectureTest`: other packages (their `src/` and `tests/`) may use only `Party\PublishedLanguage` and subscribe
  only to Party's public events.

**Exit criteria**: the Party library is stable: model, read models and public events covered in CI by model,
database, contract and architecture tests; its public events are consumed by a contract test on the consumer side;
architecture tests prevent other packages from importing Party internals.

## Phase 1b — Ordering

**Status: done (2026-11-25)** — the pipeline is green on `master`; the exit criteria are met. Started on 2026-11-24, before Product
([card](./contexts/ordering.md), [ADR 0006](../../adr/0006-ordering-across-deployments.md)). Done:

- the model, local and remote fulfillment, the reply address, the price snapshot, the DBAL repository with the outbox;
- queries across orders (`OrderQueriesGateway`, answered from the stored orders with GIN indexes);
- JSON schemas of the public events, of `ordering.update_fulfillment_state` and of `OrderFinished`, with contract tests
  from both sides;
- the whole remote flow on PostgreSQL and RabbitMQ (`RemoteFulfillmentFlowIntegrationTest`): a fulfiller in another
  service fulfils and fails orders through `public.ordering.order_confirmed` and `ordering.update_fulfillment_state`,
  and an orderer in another service receives `OrderFinished`. It found a name clash: the reply channel is now
  `ordering.replies`, because the Distributed Bus consumer of the `ordering` service is an endpoint named `ordering`.

- decided: orders carry no business date on their transitions, Ordering being an orchestration model
  ([card](./contexts/ordering.md#decisions));
- reopened on 2026-11-25 after a review against the Ordering archetype, and delivered: `Order` is event-sourced, so
  the history of changes after placement (what, when, why) is kept; hand-written event converters; the queries read a
  synchronous projection of the order stream; the moment of pricing (`pricedAt`) in the price snapshot; a line removed
  from a confirmed order is published with its reason (`public.ordering.order_line_removed`).

**Exit criteria**: the Ordering library is stable: the remote flow above is green on RabbitMQ in CI, the contracts of
every message Ordering sends or accepts are tested, and the architecture tests guard its published language.

## Phase 2 — Product

**Status: done (2026-11-30)**: the pipeline is green on `master`; the exit criteria below are met
([card](./contexts/product.md)). Delivered in three stages:

- **2a — definitions (done, 2026-11-26)**: event-sourced `ProductDefinition` with hand-written converters
  ([ADR 0009](../../adr/0009-event-sourced-product-definitions-with-immutable-versions.md)); draft → publish →
  withdraw, versions valid by date; a synchronous read model with `ProductQueriesGateway` (version valid at a date,
  history, definitions by kind and name); four public events with JSON schemas and contract tests on both sides (a
  stand-in Catalog), checked on the outbox; `PublishedLanguageBoundaryTest` and `ArchitectureTest`.
  `JsonFileProductTypeRepository` is removed.
- **2b — product relationships (done, 2026-11-26)**: event-sourced `ProductRelationship` with the closed
  vocabulary, quantities on compositions, default and customer defining policies against the graph read model (no
  self-links, defined products, no duplicates, no cycles); components exploded with multiplied quantities, where-used,
  related products; relationships of a withdrawn definition ended asynchronously; two public events with schemas and
  contract tests.
- **Before 2c — phparkitect (2026-11-26)**: package boundaries as rules in `phparkitect.php`, checked in CI
  (`composer phparkitect`); the reflection tests keep only what a namespace rule cannot see.
- **2c — product–party links (done, 2026-11-27)**: event-sourced `ProductPartyLink` with Product's own role
  vocabulary and party identifier; default policies (published product, party known, no duplicates) and customer rules
  (role vocabulary, parties per role); Product's record of known parties fed by Party's registration events on its own
  `product.party_events` channel, deduplicated, with a consumer-side contract test on Party's schemas; parties of a
  product, products of a party, parties of an assembly's components; two public events with schemas and contract
  tests. Roles are not checked against Party, and links are not flagged for review until Party publishes the removal
  of a party ([ADR 0005](../../adr/0005-product-references-parties.md#implementation)). Product must be deployed
  before Party first publishes, or Party re-publishes its registrations to it
  ([ADR 0010](../../adr/0010-initial-state-of-a-new-consumer-of-public-events.md)).

Scope ([card](./contexts/product.md)):

- ✅ 2a: persistent definitions replacing `JsonFileProductTypeRepository`; versioned definitions with a draft →
  publish workflow.
- ✅ 2b: product relationships as separate entities with a closed vocabulary — commercial (`REPLACED_BY`,
  `COMPLEMENTED_BY`, `COMPATIBLE_WITH`, …) and structural (`CONSISTS_OF` with quantities, `SPARE_PART_FOR`,
  `ACCESSORY_FOR`) — created through defining policies (no self-links, no cycles), with a graph read model for
  components, where-used and related products.
- ✅ 2c: product–party links (manufacturer, brand owner, importer) after Party publishes public events
  ([ADR 0005](../../adr/0005-product-references-parties.md)).
- ✅ 2a: public events carrying the published definition, with JSON schemas and contract tests; 2b added those of
  relationships, 2c those of links.

**Exit criteria**: a definition can be drafted, published and queried as valid at a date through Product's
gateways; a multi-level composition can be exploded and a component's where-used listed; the manufacturers of an
assembly's components can be listed (the pen example in the [Product card](./contexts/product.md)); a published
version is consumed by a contract test standing in for Catalog.

## Phase 3 — Catalog (minimal PIM)

Before Catalog (done locally, 2026-11-30): re-publication of public events to a new consumer
([ADR 0010](../../adr/0010-initial-state-of-a-new-consumer-of-public-events.md)) in Messaging, Party and Product, so
that Catalog, and Product's known parties, can start in an installation that already holds data. The console command
that starts it comes with the runtime packages.

**Status: done locally (2026-12-01).** In three stages:

- **3a — catalog entries (done locally, 2026-11-30)**: `packages/catalog`; event-sourced `CatalogEntry` referring to a
  definition (the version shown is the one valid at the moment asked about), texts per locale, channels, validity,
  metadata, draft → published → withdrawn; Catalog's record of Product's definitions fed by its public events on
  `catalog.product_events`, with a consumer-side contract test; entries of a withdrawn definition withdrawn through
  events (`catalog.housekeeping`); the offer of a channel in a locale at a moment; three public events with schemas,
  contract tests and re-publication.
- **3b — categories and search (done locally, 2026-11-30)**: event-sourced `CategoryTree` per channel, revised as a
  whole (no cycles, parents in the tree, validity per category); entries placed in categories of their channels; a
  PostgreSQL full-text search (`simple` configuration) over entry texts and definition names, narrowed by a category
  and the ones below it, features of the definition version valid at the moment, and metadata; `category_tree_changed`
  and the places of an entry in its public events.
- **3c — completeness and links (done locally, 2026-12-01)**: completeness of an entry for a channel against the
  customer's requirements (texts per locale, metadata, a category, parties in roles), as a transformation; Catalog's
  records of Product's relationships and product–party links and of the names of parties from Party's events (a
  person's name erased with the person), all versioned against out-of-order delivery; related offers (replacements,
  accessories, spare parts, hints) and the parties of a product; consumer-side contract tests on Party's and Product's
  schemas. The exit criteria of phase 3 are met: Catalog, fed only by Product's and Party's public events, covers a
  channel in tests, and a definition's withdrawal reaches it through events only.

Scope ([card](./contexts/catalog.md)): catalog entries referencing product definitions, categories, validity, channels
and locales, completeness per channel, search read model; projections of Product and Party public events.

**Exit criteria**: the Catalog library, fed only by Product's and Party's public events, covers one channel in tests;
withdrawing a definition is reflected in the catalog through events only.

## Phase 4 — CRM (minimal CRM)

**Status: done locally (2026-12-01).** In three stages, each with its decision first:

- **Before CRM (done locally, 2026-12-01)**: `packages/personal-data`, the sealing of personal data moved out of Party
  for every module that keeps it ([ADR 0011](../../adr/0011-personal-data-in-crm-by-crypto-shredding.md)); Party
  unchanged in behaviour.
- **4a — interactions (done locally, 2026-12-01)**: `packages/crm`; event-sourced `Interaction` about one party with
  others in roles, recorded, amended, retracted; only with parties CRM knows from Party's registrations; the subject
  and notes sealed with the key of the party it is about and erased on `personal_data_erased` (also from the
  timelines); the timeline of a party; three public events without personal data, with schemas, contract tests and
  re-publication.
- **4b — consents (done locally, 2026-12-01)**: event-sourced `Consent` per person, purpose and channel with its
  whole history (given, other terms, withdrawn, given again); legal basis, validity and a source whose detail is
  sealed and erased with the person; whether communication is allowed at a moment; two public events without the
  detail, with schemas, contract tests and re-publication.
- **4c — leads and opportunities (done locally, 2026-12-01)**: Party's commands over the Distributed Bus first ([ADR
  0012](../../adr/0012-party-accepts-commands-over-the-distributed-bus.md): `party.register_person`,
  `party.register_organization`, `party.add_role`, outcomes to `replyTo`); opportunities (a configured pipeline with
  the probability of each stage, the plan revised with its history, linked interactions, won or lost; the pipeline,
  the forecast weighted by probability and its accuracy; the title and the next step sealed and erased with the
  person; five public events without them); leads (captured, qualified or disqualified, converted into a party Party
  registers or one CRM knows, opening their opportunity once however often Party answers; the prospect's names sealed
  and erased with the lead or the party it became; `public.crm.lead_converted`); a won opportunity makes its party a
  client in Party.

Scope ([card](./contexts/crm.md)), in this order: interaction timeline, consents, then leads and opportunities.
CRM delegates writes of party data to Party and reads Party through its own projection of Party's public events.

**Exit criteria**: the CRM library, together with Party, covers one team's process in tests; CRM holds no customer
master data of its own.

## Phase 5 — Contract packages

**Status: done locally (2026-12-02).** Decided in
[ADR 0013](../../adr/0013-message-contracts-in-packages-of-their-own.md), so that Syndication (phase 7) and the
`*-app` packages start from it.

- `packages/<module>-contract` (`archim/<module>-contract`) for Party, Ordering, Product, Catalog and CRM:
  - the module's JSON Schemas, moved with their history: `schema/public-event/` and `schema/distributed/`;
  - one class with the directories as constants (`ArchIM\Contract\<Module>\<Module>Contract`);
  - no other code and no dependencies.
- The owner and every consumer require the contract in `require-dev`. Relative paths into another module's source
  are replaced by the contract's constants.
- `phparkitect.php`: no library code uses a contract package, a contract package uses nothing, and a module's tests
  may use another module's contract package only.
- Root `composer.json` (autoload, `replace`), PHPStan paths and CI path filters: a consumer's tests run on every
  change of a contract it requires. This also covers Party's distributed schemas read by CRM, which the earlier
  filters missed. Contract packages have no tests of their own, so no suite.
- Docs: public events, module conventions, the implementation notes of ADR 0012.

PHP classes of the published language stay in their modules. Consumers keep mapping payloads into their own classes.

**Exit criteria**: no test reads another module's `src`; every package's tests pass with only the packages its
`composer.json` declares; all gates green.

## Phase 6 — Publishing the packages

**Status: done locally (2026-12-03).** Decided in [ADR 0014](../../adr/0014-publishing-the-packages.md).

- Package names with the vendor `archim` (`archim/party`, `archim/party-contract`, `archim/common`, …), the root
  `composer.json` kept as `bydomain/archim` (`"type": "project"`, not published); PHP namespaces `ArchIM\…` instead of
  `ByDomain\ArchIM\…`.
- A `README.md` in every package: the business scope of a module, what a contract or a library gives, absolute links
  to the documentation; technical requirements stay in `composer.json`. A guide for an application that installs a
  module: [using a module](../engineering/using-a-module.md).
- The test helpers modules share moved to a package of their own, `archim/testing`, so that a split package's tests
  need only what its `composer.json` declares.
- No lock file in the repository; CI tests on the lowest and the highest dependencies, for every supported PHP version
  ([ADR 0015](../../adr/0015-tests-on-the-lowest-and-highest-dependencies.md)); `doctrine/dbal: ^4.0` required where it
  is used, Ecotone from 1.328.3 and `beberlei/assert` from 3.3.2. Every package declares the libraries its code and its
  tests use, and nothing else (`composer dependencies` and `phparkitect.php`).
- `description`, licence (`Apache-2.0`, with a `LICENSE` file), `homepage` and `support` in every package; tests and
  PHPUnit configuration left out of the archives (`.gitattributes`).
- `.github/workflows/split.yml`: every library split into `github.com/ByDomain/archim-<package>` on every push to
  `master` and tag `v*`, the packages read from `packages/`, runtime packages excluded; it runs once `SPLIT_ENABLED` is
  set.
- Outside the repository, before the split runs: the target repositories, the secret `SPLIT_TOKEN` in the environment
  `split` (only `master` and tags `v*`), the variable `SPLIT_ENABLED`, the packages registered on Packagist under the
  vendor `archim`.

**Exit criteria**: every library has a README and complete metadata, `composer validate` passes for each, the split
workflow is ready, and all gates are green.

## Phase 7 — Syndication

Scope ([card](./contexts/syndication.md)): the first channel connector (export) and the first import, both chosen
with the first customer.

## Phase 8 — Later

- **Runtime and deployment** (`*-app`): to be planned; see [below](#runtime-and-deployment).
- **Assets** (digital assets for catalog entries) and **Pricing** (price components instead of prices on products).
- **Ecotone Enterprise**: adopt when a named need appears — an Orchestrator for multi-step processes, Distributed Bus
  with Service Map, partitioned or streaming projections for read-model scale, multi-tenant projections. Record the
  adoption in an ADR that supersedes [ADR 0002](../../adr/0002-ecotone-open-source-first.md).

### Runtime and deployment

Not planned yet; collected here so that nothing decided so far is lost:

- Runtime packages `packages/<module>-app` ([ADR 0004](../../adr/0004-deployment-unit-per-module.md)), `party-app` as
  the first candidate: Symfony kernel, configuration per environment, own database and migrations (today the schema
  comes from Ecotone and the libraries, for example the `OrdersProjection` initialization), processes (HTTP API, outbox forwarder,
  consumers); how an image resolves local packages (Composer `path` repositories or the root `composer.json`).
- HTTP API v1 of every module with its OpenAPI definition ([HTTP API changes](../engineering/http-api-changes.md)).
- Authentication and authorisation as in [ADR 0007](../../adr/0007-authentication-with-symfony-security.md): the
  `api` firewall, the claims-based user provider shared by all `*-app` packages, voters, problem+json for 401 and 403,
  functional tests in Behat with tokens signed by a test key set; `ext-gmp` in the runtime image.
- Container images built in CI and pushed to the GitHub Container Registry (`ghcr.io`) only when a module or a package
  it depends on changed; deployment per module.
- First end-to-end check: a module deployed on its own to a staging environment accepts an authenticated HTTP command
  and publishes the public event through the outbox, consumed exactly once in effect by a second deployment.

## Definition of done for a module

- Tests of the package green in CI: model, database, contract and architecture tests.
- JSON schemas of the messages the module publishes or accepts updated; breaking changes released as new versions
  next to the old ones.
- Card in `target-model/contexts/` updated: status table and open points.

Once modules are deployed, also:

- OpenAPI definition updated.
- Migrations and post-deploy steps (projection initialisation, backfills) listed in the module's release notes.
- Outbox forwarder and consumers of the module running after deployment; outbox backlog and dead letter checked.
