<p align="center">
  <img src="../../archim-logo-dark.svg" alt="ArchIM — Archetype-based Information Management" width="480">
</p>

# Archetypes

An archetype is a generic, reusable model of a recurring business problem (who is involved, what is sold, what is ordered, what is in stock, how much it costs, which rules apply). ArchIM uses archetypes as upstream building blocks and keeps the language specific to product information and customer relationships in the modules that orchestrate them.

## Archetypes in this knowledge base

- [Party](./party.md) — persons and organizations identified once and given meaning through roles, relationships, registered identifiers, addresses and capabilities.
- [Accounts and access](./accounts-and-access.md) — how a party gets into the system (accounts, authentication) and what it may do there (authorization), kept apart from the party itself.
- [Product](./product.md) — product types defined as data (features, packages, identifiers) rather than as classes.
- [Ordering](./ordering.md) — orders with lines, parties in roles and a fulfillment process plugged in by the domain.
- [Inventory](./inventory.md) — concrete instances of products, availability and reservations.
- [Pricing](./pricing.md) — price components and calculators composed from configuration and evaluated for given parameters.
- [Rules, applicability and scoring](./rules-and-applicability.md) — rules as named, composable predicates whose configuration lives in data and whose applicability is decided per rule.
- [Accounting](./accounting.md) — movement of value between accounts through balanced transactions.
- [Graphs](./graphs.md) — when the result depends on how things are connected, relationships become first-class edges with direction, name and validity.
- [Plan and execution](./plan-and-execution.md) — a plan and what actually happened are separate things, and the difference between them is worth modelling.
- [Qualifications and capabilities](./qualifications-and-capabilities.md) — qualifications, rights and certificates modelled as capabilities of a party, checked against requirements.

## Combining archetypes with the domain

### Principles

- A generic archetype is an upstream with an Open-Host Service; it supports processes but does not take them over.
- A generic accepts data, not intentions, and knows nothing about the domain. The domain translates its own language into the language of the archetype.
- Events coming from other contexts pass through an ACL that maps them onto the internal model; a process manager may aggregate several events into one.
- An archetype is a pattern, not necessarily code to copy. Deployment variants include a separate API, a fork, or an instance per client.
- An archetype can be overengineering: with a few stable cases, start with plain conditionals; a simple calculator in code is often enough.
- When processes are fundamentally different, one archetype will not serve them all.

### Anti-patterns

- A stateful archetype distributed as a library — a Shared Kernel without history.

### How ArchIM combines them

ArchIM is built from archetype modules, each in its own package and each deployable on its own:

| Archetype | Package | Role in ArchIM | Status |
|---|---|---|---|
| [Party](./party.md) | `packages/party` | who: customers, contacts, partners, suppliers, manufacturers — the base of CRM | implemented in part |
| [Product](./product.md) | `packages/product` | what may be offered: product types, features, packages — the base of PIM | implemented in part |
| [Rules and applicability](./rules-and-applicability.md) | inside `packages/product` | when a definition or offer applies | implemented in part |
| [Qualifications and capabilities](./qualifications-and-capabilities.md) | inside `packages/party` | what a party is able or entitled to do | implemented in part |
| [Pricing](./pricing.md) | — | how much, as a later module | planned |
| [Accounts and access](./accounts-and-access.md) | — | who may sign in and act | to be decided |
| [Graphs](./graphs.md), [Plan and execution](./plan-and-execution.md) | — | modelling patterns used inside Party, Catalog and CRM | applied per module |
| [Ordering](./ordering.md), [Inventory](./inventory.md), [Accounting](./accounting.md) | — | out of scope of the first releases | not planned |

The specific modules — [Catalog](../target-model/contexts/catalog.md) on the PIM side and [CRM](../target-model/contexts/crm.md) on the CRM side — orchestrate these archetypes: they reference parties by `PartyId` and products by `ProductIdentifier`, map their own language onto the archetypes' published language, and never write into an archetype's storage. Events from other modules enter through ACLs that translate public events into the receiving model.

The full map, with the direction of every dependency, is in the [target model](../target-model/README.md).
