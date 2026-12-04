<p align="center">
  <img src="../../archim-logo-dark.svg" alt="ArchIM — Archetype-based Information Management" width="480">
</p>

# Target model

ArchIM (Archetype-based Information Management) delivers **product information management (PIM)** and **customer
relationship management (CRM)** as a set of modules built on software archetypes. Every module is a separate bounded
context, developed in one monorepo and deployed on its own.

This document is the map: principles, the context map, and one card per context. The order in which modules are built
and deployed is in the [roadmap](./roadmap.md). Decisions are recorded in [`docs/adr/`](../../adr/README.md).

## Principles

1. **Every module is a separate deployment unit.** Own HTTP API, own database, own consumers and outbox forwarder.
   No shared tables or event streams, no synchronous calls to another module inside a consistency rule. Modules may be
   co-deployed for a small installation, but the code never relies on it.
2. **One source of truth for every main question**; every fact has exactly one emitter. Main questions are listed per
   context below.
3. **Asynchronous integration only through the owner's public events**, published over AMQP (RabbitMQ) through a
   transactional outbox ([outbox](../engineering/outbox.md), [public events](../engineering/public-events.md)).
   Event-sourcing events stay private. Consumers deduplicate and are idempotent.
4. **Synchronous access only through the owner's HTTP API** ([HTTP API changes](../engineering/http-api-changes.md)).
   Data needed to decide travels in the event or lives in the consumer's own projection.
5. **One transaction per command within one module**; other modules change only asynchronously.
6. **Generic archetypes are upstream.** Party and Product are Open-Host Services with a Published Language; they know
   nothing about CRM or catalog processes. Specific modules conform to them or translate through an ACL.
7. **Party is the only source of parties, their roles, relationships, identifiers and addresses.** CRM delegates
   writes of party data to Party; it does not keep its own customer master data.
8. **Product is the only source of product definitions**, of their composition and relationships; offers (Catalog)
   and channel exports (Syndication) reference definition versions, never copy their logic. The parties that stand
   behind a product (manufacturer, brand owner) are Product attribution's, a module over Product and Party
   ([ADR 0021](../../adr/0021-product-attribution-module.md)). What a party is able or entitled to do with a product
   (service partner, reseller) is a capability in Party.
9. **The Ecotone aggregate is the default form for state writes**; cards say which aggregates are consistency units
   and for which rule.
10. **Only Ecotone features under the Apache-2.0 licence** until the Enterprise licence is adopted
    ([ADR 0002](../../adr/0002-ecotone-open-source-first.md), list in
    [module conventions](../engineering/module-conventions.md#ecotone-licence-boundary)).
11. **`packages/common` holds only generic, stateless types**; a module's language never goes there.

## Context map

```mermaid
flowchart LR
    subgraph generic [Generic archetypes - OHS / Published Language]
        Party
        Product
        Ordering
        Pricing[Pricing - later]
    end
    Attribution[Product attribution]
    subgraph pim [PIM]
        Catalog
        Assets[Assets - later]
        Syndication
    end
    subgraph crm [CRM]
        CRM[CRM: interactions, consents, pipeline]
    end
    IAM[Identity and Access: Access module]
    External[(Customers' systems: e-commerce, marketplaces, ERP)]

    Product -- "public events: published definitions, compositions (ADR 0021)" --> Attribution
    Party -- "public events: registered parties (ADR 0021)" --> Attribution
    Attribution -- "public events: product-party links (CS)" --> Catalog
    Product -- "public events, HTTP (CS)" --> Catalog
    Party -- "public events (ACL)" --> Catalog
    Pricing -. "price components" .-> Catalog
    Assets -. "asset references" .-> Catalog
    Catalog -- "public events (CS)" --> Syndication
    Product -- "public events (CS)" --> Syndication
    Syndication -- "ACL" --> External
    External -- "imports via HTTP (ACL)" --> Syndication
    Party -- "public events, HTTP: CRM delegates writes (CS)" --> CRM
    Catalog -. "offer references (ACL)" .-> CRM
    Party -- "roles, relationships for authorisation" --> IAM
    IAM -- "public events: accounts, roles, grants" --> Modules[Every module]
    Ordering -- "public events: order confirmed / cancelled; SPI in one runtime" --> Fulfillers[Fulfillers in any module]
    Fulfillers -- "fulfillment state (Distributed Bus)" --> Ordering
    Ordering -- "OrderFinished to ReplyTo" --> Orderers[Orderers in any module]
```

Arrows point from upstream to downstream. CS = Customer-Supplier, ACL = Anticorruption Layer on the downstream side.
Dotted arrows are planned for later releases.

## Contexts

| Context | Package | Kind | Main questions | Problem class | Status |
|---|---|---|---|---|---|
| [Party](./contexts/party.md) | `packages/party` | generic | Who is this party? Which roles does it play, since when? How is it related to others? How can it be reached? What is it able to do (for example service or resell which products)? | resource contention (roles, identifiers), CRUD with history (names, addresses) | library done (phase 1), runtime not started |
| [Product](./contexts/product.md) | `packages/product` | generic | What can be offered? Which features may vary and within which constraints? Which products form a package? What does a product consist of, and where is a component used? How do products relate (replaces, complements, compatible)? Which definition version was valid on day X? | transformation (validation), graph (relationships, composition), contention only on publishing a version | library done (phase 2), runtime not started |
| [Product attribution](./contexts/product-attribution.md) | `packages/product-attribution` | combination of generic modules | Which parties stand behind a product in which role, since when? Which products does a party stand behind? Who makes the components of an assembly? | rules over two projections (published products, known parties), graph (composition) | library done locally (phase 7), runtime not started |
| [Catalog](./contexts/catalog.md) | `packages/catalog` | specific (PIM) | What do we offer, in which channel, market and language, from when to when? Which offers match these criteria? Is this offer complete for its channel? | CRUD with validation, presentation (search) | library done locally (phase 3), runtime not started |
| [Syndication](./contexts/syndication.md) | `packages/syndication` | specific (PIM) | What has to be sent to channel X, in its format? What did the channel accept or reject? What came in from an import? | integration and transformation | not started |
| [CRM](./contexts/crm.md) | `packages/crm` | specific (CRM) | What happened in our relationship with this party? What may we communicate (consents)? Which leads became which parties? Which opportunities are open and what is their next step? | CRUD (interactions), process (leads, pipeline), history (consents) | library done locally (phase 4), runtime not started |
| [Ordering](./contexts/ordering.md) | `packages/ordering` | generic | What is the state of this order and of its lines? Who takes part in it, in which role? Which process fulfils it, and how did it end? | process (state machine), integration | library done (phase 1b), runtime not started |
| [Identity and access](./contexts/identity-and-access.md) | `packages/access` (Access), user provider shared by all `*-app` packages | supporting | Who is signed in, on behalf of which party? May this party do this with this resource? | integration (external OIDC provider, Symfony Security in every module), rules | decided ([ADR 0007](../../adr/0007-authentication-with-symfony-security.md), [ADR 0017](../../adr/0017-access-module.md)); Access library and its Keycloak adapter done locally (phases 9 and 10), runtime not started |

Later candidates, without cards yet: **Assets** (digital assets: images, documents, their renditions and usage
rights), **Pricing** (price components per product type, channel and party; see [the archetype](../archetypes/pricing.md)).
Out of scope of the first releases: Inventory, Accounting.

## Related reading

- [Roadmap](./roadmap.md) — the order of modules and the milestones.
- [Archetypes](../archetypes/README.md) — the generic models the contexts are built on.
- [Modeling guidelines](../modeling/) — why the map looks like this.
- [Module conventions](../engineering/module-conventions.md) — how a context becomes a package and a deployment unit.
