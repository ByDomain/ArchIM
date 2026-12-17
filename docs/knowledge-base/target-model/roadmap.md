# Roadmap

The order in which ArchIM modules are built, and what "done" means for each step. The map of contexts
is in the [target model](./README.md); the rules every module follows are in
[module conventions](../engineering/module-conventions.md).

The order follows the dependency direction: generic upstreams first (Party, Product), specific modules after them
(Catalog, CRM), then access and running them (Access, the OpenID Connect provider, runtime), integration last
(Syndication). Phases 3 and 4 do not depend on each other and can run in parallel or in the order the first customer
needs.

Phases 1–6 deliver the modules as libraries (`packages/<module>`): the model, its read models, its published
language and the contracts of its messages, tested in CI. Phase 7 moves the product–party links out of Product into a
module of their own ([Product attribution](#phase-7--product-attribution)). Phase 8 adds mutation testing of the
libraries ([mutation testing](#phase-8--mutation-testing)). Phase 9 adds accounts and permissions as one more library
([Access](#phase-9--access)), phase 10 its first OpenID Connect provider ([OpenID Connect
provider](#phase-10--openid-connect-provider)). Phase 11 runs the modules: a Symfony bundle per module with its HTTP
API, the `*-app` runtime packages, authorisation, databases, deployment and a demo user interface
([runtime](#phase-11--runtime)).

## Overview

| Phase | Module | Goal | Depends on |
|---|---|---|---|
| 0 | Foundations | a green pipeline and verified messaging between modules (outbox, AMQP, consumer) | — |
| 1 | Party | stable library: read models, search, contracts of its public events, erasure of personal data; the base of CRM | 0 |
| 1b | Ordering | stable library: orders coordinating fulfillment by process, with a reply to the orderer, across deployments | 0 |
| 2 | Product | persistent, versioned product definitions with composition, relationships and product–party links (moved out in phase 7); the base of PIM | 0 (1 for product–party links) |
| 3 | Catalog | minimal PIM: the Catalog library over Product's and Party's public events | 2 (Party for references) |
| 4 | CRM | minimal CRM: the CRM library over Party (interactions, consents, then pipeline) | 1 |
| 5 | Contracts | the schemas of every module's messages in `<module>-contract` packages, required by the tests of their consumers | 1–4 |
| 6 | Publishing | every library ready for Packagist: `archim/*` names, `ArchIM` namespaces, READMEs, metadata, split repositories | 5 |
| 7 | Product attribution | product–party links moved out of Product into a module of their own; Product with no upstream | 6 |
| 8 | Mutation testing | Infection on the unit tier of every library package, nightly and on demand, outside the gates; surviving mutants reviewed | 6 |
| 9 | Access | stable library: accounts by issuer and subject linked to a party, roles, grants, the modules' permission catalogues, its public events and contract; the provider directory as a port | 6 |
| 10 | OpenID Connect provider | Keycloak as the first provider: the adapter of the provider directory, Keycloak in `compose.yaml`, a test issuer of signed tokens | 9 |
| 11 | Runtime | a Symfony bundle per module with its HTTP API, `*-app` runtime packages, Access's API, authorisation in every module, know-how, a demo user interface, deployment | 7, 10 |
| 12 | Syndication | first channel connector and first import | 2, 3, 5, 11 |
| 13 | Later | Assets, Pricing, Ecotone Enterprise | as needed |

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
[ADR 0013](../../adr/0013-message-contracts-in-packages-of-their-own.md), so that Syndication (phase 10) and the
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
  module: [using a module](../../guides/using-a-module.md).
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

## Phase 7 — Product attribution

**Status: done locally (2026-12-04).** Decided in [ADR 0021](../../adr/0021-product-attribution-module.md),
superseding [ADR 0005](../../adr/0005-product-references-parties.md). A model change, done before the runtime so that
no API or permission is built for links in Product (phase 11).

- `packages/product-attribution` (`archim/product-attribution`, `ArchIM\ProductAttribution`) with
  `archim/product-attribution-contract`: the `ProductPartyLink` aggregate, its role vocabulary, defining policies,
  commands, gateway and link queries, moved out of Product unchanged.
- Its own projections of Product's public events (published and withdrawn product and package types, relationships,
  with the `CONSISTS_OF` traversal) and of Party's (known parties); it never reads Product's tables.
- Its public events `public.product_attribution.product_party_link_added` and `…_invalidated` with schemas and contract
  tests; Product stops publishing `public.product.product_party_link_*`, and `archim/product-contract` drops them.
- Catalog consumes the new events, and its contract tests require `archim/product-attribution-contract`.
- Product loses `archim/party-contract`, the `product.party_events` channel and the record of known parties.
- Re-publication ([ADR 0010](../../adr/0010-initial-state-of-a-new-consumer-of-public-events.md)) of the new module's
  history; Product's re-publishable history loses the link events.
- The cards of Product, Catalog and Product attribution, the package table of the README and `phparkitect.php` updated.

As built:

- The module keeps its own `ProductId` (`{type, value}`, the shape of Product's identifier and of the links' payload),
  a DBAL channel per upstream (`product_attribution.product_events`, `product_attribution.party_events`) and tables
  and names of its own (`product_attribution_*`, stream `product_attribution_link`).
- Of Product's relationships it records only `CONSISTS_OF`, the edges the parties of components follow; a product is
  published from the earliest `validFrom` of its versions until its withdrawal, as Product's own policy reads it.
- Catalog receives the links on `catalog.product_attribution_events` (`ProductPartyLinks`), its table unchanged.
- Product's `ArchitectureTest` asserts that Product follows no other module's public events.
- Outside the repository, before the split runs: the repositories `archim-product-attribution` and
  `archim-product-attribution-contract` and their packages on Packagist.

**Exit criteria**: Product and Party are tested in isolation, with no projection of each other; Product attribution
passes its model, database and contract tests against the contracts of Product and Party; Catalog's tests pass on the
new events; all gates are green.

## Phase 8 — Mutation testing

**Status: in progress.** Decided in [ADR 0022](../../adr/0022-mutation-testing-with-infection.md). Hand mutations prove
the rule a change adds; mutation testing shows the assertions nobody thought were missing, across the libraries.

| Item | Status |
|---|---|
| `mutation-testing.php` (`composer mutation`): Infection as a pinned PHAR checked by SHA-256, outside every `composer.json`; each library package on its own `phpunit.xml.dist` (integration group excluded), `--only-covering-test-cases`, reports in `var/infection/<package>/` | ✅ 2026-12-04 |
| `.github/workflows/mutation.yml`: nightly on `master` and on demand, not a required check, no minimum score; scores in the job summary, reports in the `mutation-reports` artifact | ✅ 2026-12-04 |
| Testing guidelines and module conventions say how mutation testing is used in ArchIM | ✅ 2026-12-04 |
| Surviving mutants reviewed per package; tests strengthened where a mutant shows a real gap, equivalent mutants left alone | ✅ 2026-12-04 |
| Whether the nightly run signals a package below a minimum score (never a gate on pull requests), decided on stable numbers (a new ADR) | ⬜ |

Baseline (2026-12-04, Infection 0.35.15, unit tier, covered code only), and after the review of the surviving mutants
on the same day:

| Package | Mutants | Escaped | Covered code MSI | After the review: escaped | Covered code MSI |
|---|---:|---:|---:|---:|---:|
| `archim/catalog` | 307 | 54 | 82% | 5 | 98% |
| `archim/common` | 234 | 39 | 83% | 17 | 93% |
| `archim/crm` | 671 | 83 | 87% | 8 | 99% |
| `archim/messaging` | 149 | 37 | 75% | 8 | 94% |
| `archim/ordering` | 612 | 115 | 81% | 42 | 93% |
| `archim/party` | 1179 | 122 | 89% | 76 | 94% |
| `archim/personal-data` | 26 | 6 | 76% | 1 | 96% |
| `archim/product` | 815 | 151 | 81% | 57 | 93% |
| `archim/product-attribution` | 141 | 27 | 80% | 3 | 98% |

Access, added in phase 9 (2026-12-04): 434 mutants, 36 escaped at first, 13 after the review (97% covered code MSI),
all equivalent: `array_values` and sorting of lists already built in order, the subject the in-memory provider
directory derives, the in-memory channel of Party's events no model test uses, an early return before an empty query.

The Symfony bundles, added in phase 11a (2026-12-09): `runtime-symfony-bundle` 169 mutants, 11 escaped (93% covered
code MSI), `party-symfony-bundle` 47 mutants, 13 escaped (72%). Every test kernel compiles its own container, so that
the coverage of a bundle's wiring belongs to each test that boots one; their covering tests then run longer than
Infection's default timeout, which `mutation-testing.php` raises to 60 seconds for bundles. What escapes is equivalent
(Ecotone's defaults behind a `#[ServiceContext]` it skips when not public, an event Symfony infers from the listener's
argument, `normalizeKeys` on keys without dashes) or reached only by the integration group and the Behat scenarios (the
outbox, Party's migrations, the controllers other than the one a unit test calls).

The mutants left after the review are mostly equivalent or out of the unit tier's reach: type guards of arrays
(`allIsInstanceOf`, `allString`), already checked by PHPStan; `array_values` on lists; the scale of BCMath comparisons,
the spaceship operator on numeric strings and `min`/`max` of equal values; the visibility of converters Ecotone finds
by reflection; channel configuration and erasure reached only by the integration group; the wording of messages built
from a class name in unreachable `default` arms; the JSON flags of CRM's `PartyCommandsSender`, which change only how
a payload is escaped. By package: Party's 76 are mostly type guards of arrays in commands and scopes, `array_values`
in its converters and translator, and the dead check below; Product's 57 are mostly `array_values` in its rules and
shapes, BCMath scale in the decimal range, a larger scale in the exact comparison of applicability and type
guards; Ordering's 42 are mostly type guards, `array_values` and converter visibility; Common's 17 are BCMath scale
and `min`/`max` of equal values.

Two were not equivalent; decided on 2026-12-04:

- Party's registration takes its identifier policy as `AlwaysAllowRegisteredIdentifierDefiningPolicy`, fixed in
  `Person` and `Organization`, so the check of the registered identifiers in `Party::registration` never refuses
  anything. It stays: further policies come later, defined by the user ([Party, open points](./contexts/party.md)).
- Product's applicability constraints (`between`, `greaterThan`, `lessThan`) cast the value of the context to `int`,
  so `'5.5'` was not greater than 5. Fixed: their numbers are decimal strings compared exactly
  ([Product](./contexts/product.md)). In the public events of definitions they change from integers to decimal
  strings in place, under the 0.x terms of [public events](../engineering/public-events.md#versioning); the release
  notes of the next minor release say so, and stored definitions with integers are still read.

What it does not cover stays as it is: rules held by attributes and SQL strings, and code reached only by the
integration group, are proven by the architecture tests, the integration tests and hand mutations.

**Exit criteria**: the nightly run completes for every package, the surviving mutants of every package have been
reviewed, and the decision on a minimum score is recorded.

## Phase 9 — Access

**Status: done locally (2026-12-04).** Decided in [ADR 0017](../../adr/0017-access-module.md), on top of
[authentication](../../adr/0007-authentication-with-symfony-security.md) and [one deployment per
customer](../../adr/0018-one-deployment-per-customer.md); the model is the accounts and access archetype
([card](./contexts/identity-and-access.md)). Access is built as the other modules were: a library first, tested in
CI, run by its app in phase 11.

| Item | Status |
|---|---|
| `packages/access`: accounts identified by issuer and subject, active or suspended, linked to the `PartyId` they act for; registered by an administrator or on first sign-in (a command) when the issuer is trusted, awaiting activation unless the deployment configures the issuer's accounts as active at once | ✅ 2026-12-04 |
| Machine clients registered by an administrator only, with their subject, grants and, when they act for an organization, their party | ✅ 2026-12-04 |
| Roles as named sets of permissions, the three shipped roles (`administrator`, `editor`, `viewer`), grants of a role everywhere or for one resource | ✅ 2026-12-04 |
| The modules' permission catalogues: a Distributed Bus command owned by Access that replaces a module's catalogue, default roles applied only to permissions new to Access, a permission no longer in a catalogue leaving every role | ✅ 2026-12-04 |
| Public events for accounts, roles and grants, with their translator; `access-contract` with the schemas of its public events and commands, and contract tests | ✅ 2026-12-04 |
| The provider directory as a port (invite or create a user, disable, enable, send a credentials reset), with an in-memory adapter for tests | ✅ 2026-12-04 |
| Card, module conventions and phparkitect: Access as a module (`$modules`), its tests in the root suite, mutation testing and CI like every library | ✅ 2026-12-04 |

Decided while building it (the [card](./contexts/identity-and-access.md#access-packagesaccess) has the model):

- An account's id is a name-based UUID (version 5) of its issuer and subject, so a sign-in never yields two accounts
  and a registration of a known subject reaches the account itself: the same data activates an account awaiting
  activation since its first sign-in and otherwise changes nothing, other data is refused. Grants are part of the
  account; a party is linked only once Access knows it from Party's public events (its own record, as Product
  attribution's).
- The shipped roles are defined by the first catalogue that names them as a default role, and are never removed. A
  role some account holds is not removed either; a removed role may be defined again. A role holds only permissions
  in a catalogue.
- A catalogue is ordered by the moment its deploy published it: one no later than the catalogue held changes nothing,
  so catalogues may arrive in any order. A catalogue Access cannot read fails and is kept with the failed messages;
  the command has no reply.
- The provider directory is asked for an invitation before the account is registered (it answers the subject), once
  the issuer is known to be trusted; the other calls (disable on suspension, enable on activation, credentials reset)
  follow the committed change on Access's own `access.provider_directory` channel, disabling and enabling by the
  account's status when the call runs, so a retried call never sets a stale state. Machine clients and issuers without
  a directory are left to the provider.

**Exit criteria**: Access's model, database, contract and architecture tests are green in CI; its public events and
commands have schemas in `access-contract`; no other module depends on Access yet.

## Phase 10 — OpenID Connect provider

**Status: done locally (2026-12-04).** Keycloak is the first provider ([ADR 0017](../../adr/0017-access-module.md));
signing in and validating tokens stay standard OpenID Connect
([ADR 0007](../../adr/0007-authentication-with-symfony-security.md)), so only the administration of users needs code
per provider. Its adapter is a package of its own, tested against Keycloak
([ADR 0023](../../adr/0023-provider-adapters-in-packages-of-their-own.md)).

| Item | Status |
|---|---|
| The Keycloak adapter of Access's provider directory, configured per issuer | ✅ 2026-12-04 |
| Keycloak in `compose.yaml` with a realm import (the machine clients a deployment needs, test users) | ✅ 2026-12-04 |
| Integration tests of the adapter against Keycloak, like those against PostgreSQL and RabbitMQ | ✅ 2026-12-04 |
| A test issuer: a key set and signed access tokens for the scenarios of every app | ✅ 2026-12-04 |

Decided while building it:

- `packages/access-keycloak` (`archim/access-keycloak`, `ArchIM\AccessKeycloak`): `KeycloakDirectory` over Keycloak's
  administration API through Symfony HttpClient's contracts, for one `KeycloakRealm` (server URL, realm, the client
  Access signs in with, invitation lifespan, and the public URL of the tokens' issuer when it differs). It signs in
  with the client credentials grant and takes the token again once when Keycloak refuses it.
- An invitation finds the user by address or creates them with `UPDATE_PASSWORD` and `VERIFY_EMAIL`, and mails them
  the actions they still have to take; a person who can already sign in gets no mail. Disabling a user Keycloak no
  longer has changes nothing; enabling one, or sending them a credentials reset, fails. Failures name the operation
  and Keycloak's status, never the address.
- Keycloak 26.8 accepts a token on its administration API only with the `kc-admin-api` client scope: the adapter's
  client has it as a default scope, with `manage-users` and `view-users` of `realm-management`.
- `compose.yaml` runs Keycloak (port 55480, realm `archim` from `docker/keycloak`) and Mailpit (port 55025), its SMTP
  server; CI starts both for the integration group.
- `ArchIM\Testing\Token\TestIssuer` in `archim/testing`: RS256 access tokens of a key made once per run, its key set,
  and forged tokens; a token of it and one of Keycloak carry the issuer and subject an account is identified by.

**Exit criteria**: the adapter passes its integration tests against Keycloak in CI; a token from the test issuer and
one from Keycloak carry the issuer and subject an account is identified by.

## Phase 11 — Runtime

**Status: in progress (11a and 11b done).** Decisions: [runtime packages](../../adr/0016-runtime-packages.md),
[Access](../../adr/0017-access-module.md), [one deployment per customer](../../adr/0018-one-deployment-per-customer.md),
[user interfaces on the modules' APIs](../../adr/0019-user-interfaces-on-the-modules-apis.md), [deployments of chosen
modules](../../adr/0020-deployments-composed-of-chosen-modules.md), [Symfony bundles between the modules and their
runtime packages](../../adr/0024-symfony-bundles-between-modules-and-runtime-packages.md), on top of
[authentication](../../adr/0007-authentication-with-symfony-security.md). Built as a vertical slice: Party first, end to
end from sign-in to a public event, then the other modules by the same pattern. Access and its first provider come
from phases 9 and 10; this phase gives them their bundle and app.

Each module gets three layers (ADR 0024): the module describes its own assembly, its Symfony bundle wires it into any
kernel and carries its HTTP API and migrations, and its runtime package runs the bundle. Whether modules run in kernels
of their own or together in one is configuration. The phase is split into the phases below, each implemented and
reviewed on its own; 11a settles the pattern the others follow.

- **11a — Foundation and Party**: the assembly of Party in the module, used by its test bootstrap; the configured
  addresses of modules over the Distributed Bus and the module's identity in re-publication and replies
  (`messaging`, and the senders of every module); `runtime-symfony-bundle` (the kernel's Ecotone configuration and
  connection, Messaging, problem+json errors, health and readiness); `party-symfony-bundle` (configuration, services,
  Doctrine Migrations, Party's HTTP API v1 with its OpenAPI definition in `party-contract`, Behat scenarios on a test
  kernel, an application with its own Ecotone code next to the bundle); `party-app` (kernel, configuration from the
  environment, `path` repositories and its own lock, the processes in one FrankenPHP image with PHP 8.5 and the
  extensions the packages declare, `compose.yaml` running it next to PostgreSQL, RabbitMQ and Keycloak).
  Done so far: the assembly, the addresses, both bundles, Party's API
  part 1 (registering under the ids clients choose, reading and finding parties, roles, registered identifiers), part
  2a (a person's personal data, changed and erased; an organization's names by use), part 2b (addresses under the
  ids clients choose, many of each kind), part 2c (relationships under the ids clients choose, between registered
  parties in the roles they hold), part 2d (capabilities with their operating scopes under the ids clients choose;
  validity decided at a given moment everywhere in the model) and `party-app` with its image
  (FrankenPHP 1.14 on PHP 8.5, so nginx with PHP-FPM is not needed), its processes in `compose.yaml` (profile `apps`)
  and its smoke test in CI; the image is built, not pushed, until 11g. 11a is done.
- **11b — Access**: `access-symfony-bundle` and `access-app`: just-in-time registration through `GET /access/v1/me`,
  its administration API with the OpenAPI definition in `access-contract`, the first administrator and the machine
  clients a deployment needs from configuration, the Keycloak adapter wired for the issuer it serves. In parts, each on
  its own branch: part 1 (done): `AccessAssembly` in the module, the bundle with the issuers it trusts from
  configuration (values from the environment, as the image's container is compiled when it is built), `GET
  /access/v1/me` behind the application's own firewall (Symfony Security's `oidc` token handler: a stateless firewall
  for that path only, as the user provider of 11c denies the accounts Access does not know yet, which `/me` registers),
  `401` and `403` as `application/problem+json`, the OpenAPI definition, Behat scenarios with tokens of the test issuer,
  and `access-app` with its image, its processes in `compose.yaml` next to Keycloak (keys by discovery) and its smoke
  test. Part 2 (done): the administration of accounts over HTTP (reading, registering, inviting through the issuer's
  provider directory, the party, the status, a reset of credentials, grants), the firewall over all of `/access/v1`,
  and Access authorising it from its own read model (`access.manage_accounts`, `access.grant`, held everywhere by an
  active account), and an account granting only what it holds itself (no escalation). Part 3 (done): roles over HTTP
  (read, defined or given all their permissions with one `PUT`, removed) and the catalogues read; an account puts
  into a role only permissions it holds everywhere, and may take away any; the shipped administrator keeps
  `access.manage_accounts` and `access.grant`. Part 4 (done): the step of every deploy, `archim:access:deploy` after
  the migrations: Access's own catalogue, then, at the installation only, the first administrator (issuer and
  subject) and the machine clients (JSON list from the environment) registered with their roles everywhere; a refusal
  (a role or a party not known yet, or no first administrator configured) fails the step after the rest is deployed,
  so that running it again completes the installation; once installed (the runtime's `Installations`, [ADR
  0026](../../adr/0026-installation-owned-by-the-runtime.md)), the configuration is not applied again, so that what
  an administrator changed stays changed, unless Access is installed from scratch on an empty database; Keycloak wired
  in `access-app` as the directory of its issuer (`KeycloakDirectories`), and the smoke test signing in as the first
  administrator and inviting through it. 11b is done.
- **11c — Authorisation, on Party**: `security-symfony-bundle`: the kernel's projection of Access's public events, the
  user provider reading it, `401` and `403` as problem+json, the voter of the modules' permissions, the permission
  catalogue sent to Access at deploy; Party's permissions, resource kinds and voters; the `api` firewall of ADR 0007 in
  `party-app`; Behat scenarios for an unauthenticated, a forbidden and an allowed request, with tokens signed by the
  test issuer of phase 10; `ext-gmp` in the runtime image. In two parts, each on its own branch: part 1 (done): the
  bundle, on a kernel of its tests with a module of its own (one projection per kernel in the bundle's tables, every
  fact versioned so that events out of order leave Access's state; `account-not-known` for an account not projected
  yet; `archim:security:publish-catalogues` through the kernel's outbox, forwarded by `ecotone:run
  security.catalogues`). Part 2 (done): Party's permissions (`party.view`, `party.register`, `party.change`,
  `party.personal_data`, resource kind `party`) in its catalogue, `#[IsGranted]` on its 22 routes (a route naming a
  party checks the permission on it; finding and registering need it everywhere; a relationship on either end to read
  or end, on both to add; a person's name changed or erased only with `party.personal_data`), `401` and `403` in its
  OpenAPI definition, the firewall in `party-app` (issuer and audience from the environment, keys by discovery),
  Behat with tokens of the test issuer (every scenario as an administrator Access told Party of, and the scenarios of
  authorisation), `ext-gmp` in the images of `party-app` and `access-app`, and the smoke test signing in as Access's
  first administrator after Access's history is re-published to Party. 11c is done.
- **11d — The other modules**: a bundle and an app for Product, Product attribution, Catalog, CRM and Ordering, each
  with its API, authorisation and scenarios from the start; ArchIM deployed as a monolith, several modules in one
  kernel (Party, Product and Product attribution, with a command over the Distributed Bus and a re-publication).
  CRM's keys of personal data move to its own service id (`crm.personal_data_keys`, as Party's
  `party.personal_data_keys`), so that CRM and Party in one kernel do not share one `PersonalDataKeys` service. In
  parts, each on its own branch: Product first (1a, 1b, 1c), then Product attribution with the monolith, Catalog, CRM
  with its keys, Ordering.
  Part 1a (done): `ProductAssembly` (the relationships' policy and the graph as ports), `product-symfony-bundle`
  with the definitions API (`/product/v1/definitions`: drafts defined and discarded under the ids clients choose,
  published as versions and withdrawn, versions read by number and at a moment, definitions found by what is valid at
  a moment), a definition sent and answered in the shape Product publishes it in (`product.definitions.json`, which
  the OpenAPI definition summarises), Product's permissions (`product.view`, `product.define`, `product.publish`,
  held everywhere; an editor drafts, an administrator publishes) and Behat with tokens. Part 1b (done):
  relationships under ids clients choose (`/product/v1/relationships/{id}`, added once, ended at a business date), a
  relationship read by its id (a new query of Product), the graph of a definition at a moment (components, exploded
  or not, where-used, directly or up to the top, related products by type) and values of a product type's features
  checked against the version valid at a moment. Part 1c (done): `product-app`, its image running the API and every
  consumer (`product`, `product.housekeeping`, the outbox forwarders, Access's events and the catalogue), its
  processes in `compose.yaml`, the audience `archim-product` for the realm's test client, and a smoke test next to
  Access: the first administrator, let in after Access's history is re-published to Product, publishes definitions,
  the public event reaches the broker, and a withdrawal ends a relationship through `product.housekeeping`.
  Product attribution in three parts. Part 2a (done): `ProductAttributionAssembly` (the links' policy and graph as
  ports, its two channels of Party's and Product's events, its migration and history), a link by its id
  (`ProductAttributionQueriesGateway::link`), a UUID product identifier held in lower case as Product holds it,
  `product-attribution-symfony-bundle` with `/product-attribution/v1` (links under UUIDs clients choose, added, read
  and ended; the parties of a product and of an assembly's components, the products of a party, at a moment), its
  OpenAPI definition in `product-attribution-contract`, the catalogue `product-attribution` (`.view`, `.link`) and
  Behat scenarios receiving Party's and Product's public events, built from their schemas, on the module's channels;
  the query of a request read once for every bundle (`JsonBody::ofQuery`). Part 2b (done): `monolith-example`,
  ArchIM deployed as a monolith ([ADR 0028](../../adr/0028-examples-of-deployments.md)): Party, Product and Product
  attribution in one kernel under the service name `monolith`, reaching each module at it, with Behat scenarios on
  PostgreSQL and RabbitMQ of a command another deployment sends Party over the Distributed Bus, Party's and Product's
  public events reaching Product attribution through the broker, and the re-publication of their history to Product
  attribution deployed after them; the Behat job of CI got RabbitMQ. Part 2c (done): `product-attribution-app`, its
  image running the API and every consumer (`product_attribution`, its channels of Party's and Product's events, the
  outbox forwarders, Access's events and the catalogue), its processes in `compose.yaml`, the audience
  `archim-product-attribution` for the realm's test client, and a smoke test deploying it after Access, Party and
  Product: what they made before is unknown until they re-publish their histories to it, what they make once it runs
  reaches it through the broker, and both are linked.
  Catalog in three parts. Part 3a (done): `CatalogAssembly` (the requirements of completeness as its port, none by
  default, its four channels, its migration and history), an entry by its id with its whole content
  (`CatalogQueriesGateway::entry`, one `CatalogEntryRecord` for it and `entriesOf`), `catalog-symfony-bundle` with
  `/catalog/v1` (entries under UUIDs clients choose, drafted by the first `PUT` and their whole content replaced by every
  later one, read, published and withdrawn; the entries of a product; the offer of a channel in a locale at a moment),
  its OpenAPI definition in `catalog-contract`, the catalogue `catalog` (`.view`, `.edit`, `.publish`) and Behat
  scenarios receiving Product's public events, built from its schemas, on the module's channels. Part 3b (done): the
  category tree of a channel over HTTP (read and replaced whole, based on the version read, a publisher's) and the
  categories it shows at a moment, the search of the offer (`POST /catalog/v1/offer/search`: text, a category with the
  categories below it, features, metadata), the completeness of an entry and the incomplete entries of a channel, with
  the requirements written per channel in the bundle's configuration (`archim_catalog.completeness`) or the
  application's port, the offers related to a product and the parties of a product, with Behat scenarios receiving
  Product attribution's and Party's public events as well. Part 3c (done): `catalog-app`, its image running the API and
  every consumer (`catalog`, its channels of Product's, Product attribution's and Party's events, the housekeeping, the
  outbox forwarders, Access's events and the catalogue), its processes in `compose.yaml`, the audience `archim-catalog`
  for the realm's test client, and a smoke test deploying it after Access, Party, Product and Product attribution: a
  product made before is unknown until Product re-publishes its history to it, and with every history re-published
  its entry is offered with its related offer and its manufacturer, named; what they publish once it runs reaches it
  through the broker (a new product, a new name, a link and a relationship ended, a definition withdrawn, which
  withdraws its entry).
  CRM in three parts. Part 4a (done): `CrmAssembly` (the pipeline as its port, empty by default, its two channels, its
  migration and history), CRM's keys of personal data under their own service id (`crm.personal_data_keys`), so that
  a kernel running Party too never seals CRM's data with Party's keys, an interaction by its id
  (`CrmQueriesGateway::interaction`, retracted ones too), `crm-symfony-bundle` with `/crm/v1` (interactions under UUIDs
  clients choose, recorded by the first `PUT` and amended whole by every later one, whom they are about never
  changing, retracted and read; the timeline of a party; the consents of a person, given, withdrawn, read whole and in
  force at a moment), its OpenAPI definition in `crm-contract`, the catalogue `crm` (`.view`, `.edit`, `.sell`,
  `.erase`) and Behat scenarios receiving Party's public events, built from its schemas, on the module's channel,
  Party's erasure included. Part 4b (done): opportunities over HTTP (one resource replaced by `PUT`, its stage and
  plan changing, whom it is with and its title fixed; won, lost, interactions linked; the open ones, the forecast and
  its accuracy), the pipeline written in the bundle's configuration (`archim_crm.pipeline`) or the application's port,
  not both, leads over HTTP (captured, their prospect fixed, qualified, disqualified, converted by `POST` into a party
  Party registers, `202`, or one CRM knows, `200`, their personal data erased), the value an opportunity was won for
  read in its own currency, and CRM in `monolith-example` next to Party: a lead converted into a person Party
  registers, made a client once its opportunity is won, and erased in Party and so in CRM, all through the broker,
  with Party's answers to CRM's commands among the kernel's processes. Part 4c (done): `crm-app`, its image running
  the API and every consumer (`crm`, its channels of Party's events and of its commands to Party, the outbox
  forwarders, Access's events and the catalogue), no pipeline unless the customer writes one, its processes in
  `compose.yaml`, the audience `archim-crm` for the realm's test client, and a smoke test deploying it after Access
  and Party on its image with a pipeline added: an organization registered before is unknown until Party re-publishes its history, then an opportunity
  with it opens; a lead converted is registered in Party as a person, its opportunity won makes the person a client,
  and Party's erasure of the person reaches CRM, all through the broker.
  Ordering in two parts. Part 5a (done): `OrderingAssembly` (the local fulfillers and the role policies as its ports,
  none by default, its channel `ordering.replies` behind the outbox, its migration, no history to re-publish), the lines
  of an order unique by id, the issues of the last progress kept in `OrdersProjection`, an order read as it stands and
  orders found by a party, its role, their process and status (`OrderQueriesGateway::order` and `::find`),
  `ordering-symfony-bundle` with `/ordering/v1` (orders under UUIDs clients choose, placed as drafts by the first
  `PUT` with their parties and first lines, whose process and parties never change, confirmed and cancelled under
  their own paths; lines under UUIDs clients choose, added to a draft and removed, from a confirmed order with a
  reason), its OpenAPI definition in `ordering-contract`, the catalogue `ordering` (`.view`, `.order`) and Behat
  scenarios with the fulfiller's reports received as the Distributed Bus delivers them. A fulfillment is reported over
  the Distributed Bus only. Part 5b (done): `ordering-app`, its image running the API and every consumer (`ordering`,
  the replies' outbox and channel, the outbox of public events, Access's events and the catalogue; no re-publication,
  Ordering having no history), its processes in `compose.yaml`, the audience `archim-ordering` for the realm's test
  client, and a smoke test deploying it after Access, playing the fulfiller of another deployment: an order confirmed,
  a line removed with a reason and another order cancelled reach it through the broker, and its progress, sent over
  the Distributed Bus, moves an order to processing and fulfilled, and cancels a failed one with its issue.
- **11e — Know-how**: guides for running ArchIM locally, installing a module's bundle into an existing Symfony
  application (the firewall, the kernel's connection, the addresses of other modules), the conventions of a bundle and
  a runtime package, adding a permission and a voter, configuring an OpenID Connect provider (Keycloak as the example),
  deploying a module and its post-deploy steps. In two parts, in `docs/guides/`. Part 1 (done): running ArchIM locally,
  using a module moved there from the engineering practices and grown with installing a bundle into an existing
  Symfony application (the kernel's connection, its service name, the addresses of other modules, the firewall, the
  ports), and deploying a module (what a deployment needs, the steps of every deployment, the histories a module
  joining a running system asks for, the checks). Part 2 (done): building a module's bundle and runtime package (their
  files, their tests, what the repository registers for them), adding a permission (its catalogue entry, its check,
  where it is told, its tests, how Access applies a changed catalogue) and a module's own voter (an example under the
  `unanimous` strategy: a rule that only takes away what a permission gave), and configuring an OpenID Connect
  provider (what ArchIM asks of one; Keycloak's realm, clients and audiences; the first callers in Access; another
  provider).
- **11f — Demo**: `demo-app` (Symfony, Twig, Symfony UX) as a backend for frontend: sign-in at the provider, screens
  over the modules' APIs (parties, products, catalog, CRM), demo data loaded through the APIs, all of it in
  `compose.yaml`. `packages/` holds only what is published, so the demo lives in the repository's root as `demo-app`,
  with the examples of deployments beside it. In parts. Part 1 (done): `monolith-example` moved from `packages/` to
  the root, the monorepo's tooling (monorepo-builder, `composer dependencies`, phparkitect, PHP CS Fixer, the Behat
  job of CI) following it there, and the split no longer excluding examples. Part 2 (done): `demo-app` signing in
  at the provider (authorization code with PKCE, `knpuniversity/oauth2-client-bundle`, the confidential client
  `archim-demo`), refreshing the access token, signing out at the provider too, and who is signed in as Access tells
  it, with its own tests, analysis and smoke test in CI. With it every token of the local stack names one issuer, the
  address the browser reaches Keycloak at (`http://localhost:55480/realms/archim`), and each runtime package fetches
  the issuer's keys where its processes reach the provider (`<MODULE>_DISCOVERY`). Part 3 (done): Party's screens,
  finding parties by name, a party with its addresses, and registering a person or an organization through a form
  showing what Party refuses; a page a module refuses, or that a module not started cannot give, says so. Part 4
  (done): Product's screens, finding the definitions valid now, a definition with the version valid now, its draft
  and its versions, defining the draft of a product type with its features, and publishing it as the next version.
  Part 5 (done): Catalog's screens, what a channel offers now in a locale, the entries of a product definition,
  drafting an entry of it under a name in one locale in its channels, and an entry with its publication and its
  withdrawal from now; the demo's smoke test deploys Product attribution and Catalog too. CRM's screens in two parts.
  Part 6a (done): from a party's page its timeline, recording an interaction about it and retracting one, and a
  person's consents, giving one from now and withdrawing it; moments filled in in the demo's time zone and sent in
  UTC. Part 6b (done): CRM's selling, the open opportunities, opening one, moving it and revising its plan, winning and
  losing it, the forecast of a period, and leads with their capture, qualification, disqualification and conversion
  into a party; CRM runs in the demo on its image with the demo's sales pipeline (`demo-app/crm`, a customer's part
  CRM's image ships none of). Then the demo data.
- **11g — Deployment descriptions** ([ADR 0020](../../adr/0020-deployments-composed-of-chosen-modules.md)): one image
  per runtime package, every image built on every build from one commit and tagged alike in `ghcr.io` (`dev-master` on
  every merge to `master`, the version and `latest` on a `v*` tag), a reference `compose.yaml` and a Helm chart with the
  default modules (Party, Product, Access) always on and the others optional, end-to-end scenarios on the default
  selection and on the full system; presets as values files, migrations as Helm hooks, re-publication as a Job run by
  hand, infrastructure by address or as optional subcharts (Keycloak's realm import creating the machine clients), the
  chart published with the images, a scheduled clean-up of untagged images. The release workflow takes over the split of
  `v*` tags from `split.yml`; ADR 0014's trigger, phase 6's wording and the CI paragraph of module conventions change
  with it.

**Exit criteria**: from a clean checkout, `docker compose up` runs every module, Access, Keycloak and the demo; a user
signs in, sees and changes data allowed by their grants and is refused the rest; a change made through one module's API
reaches another module through the outbox; several modules run in one kernel by configuration alone; every bundle's
Behat scenarios, every app's smoke tests, Access's tests and the gates are green in CI; every merge to `master`
publishes every app's image as `dev-master`, and a `v*` tag publishes them all under its version and `latest`; the
default selection (Party, Product and Access) installs and runs from the same chart with the optional modules disabled.

## Phase 12 — Syndication

Scope ([card](./contexts/syndication.md)): the first channel connector (export) and the first import, both chosen
with the first customer. Its connectors call the modules' APIs and authenticate as machine-to-machine clients
(phase 11).

## Phase 13 — Later

- **Assets** (digital assets for catalog entries) and **Pricing** (price components instead of prices on products).
- **Ecotone Enterprise**: adopt when a named need appears — an Orchestrator for multi-step processes, Distributed Bus
  with Service Map, partitioned or streaming projections for read-model scale, multi-tenant projections. Record the
  adoption in an ADR that supersedes [ADR 0002](../../adr/0002-ecotone-open-source-first.md).
- **Runtime after phase 11**: staging and production deployment, FrankenPHP worker mode, the first end-to-end check on
  staging (a module deployed on its own accepts an authenticated HTTP command and publishes the public event through
  the outbox, consumed exactly once in effect by a second deployment).
- **Party: well-formed registered identifiers** (found with the demo, phase 11f): `Pesel` and `TaxNumber` take any
  text, so Party registers a PESEL `123`. Each checks its own format when it is made (a PESEL's eleven digits, its
  date of birth and check digit; a VAT number's country prefix and checksum), and the API answers a malformed one
  with `422`; a change of Party's library and contract, with the identifiers already stored left to a decision
  ([Party, open points](./contexts/party.md#open-points)).
- **CRM: a timeline read further back without gaps** (found with the demo, phase 11f): the timeline is paged by the
  moment alone (`before`, the interactions that happened strictly before it), so an interaction at the same moment as
  the last one of a page, beyond the page, is never read: two calls entered for 10:00 are enough. A keyset cursor of
  the moment and the interaction's id (or an opaque cursor) reads every one; a change of CRM's query and contract
  ([CRM, open points](./contexts/crm.md#open-points)).
- **Installation wizard**: the first installation of a system led step by step, from the command line or over HTTP
  (the issuer and its directory, the first administrator, the machine clients, the modules chosen), in place of the
  configuration the deploy command of `access-app` reads in phase 11b, building on the runtime's `Installations` (ADR
  0026), whatever the topology: one kernel running every module, or a kernel per module.

## Definition of done for a module

- Tests of the package green in CI: model, database, contract and architecture tests.
- JSON schemas of the messages the module publishes or accepts updated; breaking changes released as new versions
  next to the old ones.
- Card in `target-model/contexts/` updated: status table and open points.

Once modules are deployed, also:

- OpenAPI definition updated.
- Migrations and post-deploy steps (projection initialisation, backfills) listed in the module's release notes.
- Outbox forwarder and consumers of the module running after deployment; outbox backlog and dead letter checked.
