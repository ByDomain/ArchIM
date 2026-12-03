<p align="center">
  <img src="../archim-logo-dark.svg" alt="ArchIM — Archetype-based Information Management" width="480">
</p>

# Knowledge base

The target model of ArchIM with the roadmap of modules, the engineering practices for building and changing modules,
the modeling guidelines the team applies, and the archetypes the modules are built on. Read it before designing a new
module, a new integration between modules, or a change to a generic module (Party, Product).

The guidelines cover software archetypes, domain-driven design, testing strategies and working with existing code;
every document separates general principles from how ArchIM applies them.

## Sections

### [Target model](./target-model/README.md)

Principles, the context map and one card per context ([Party](./target-model/contexts/party.md),
[Product](./target-model/contexts/product.md), [Catalog](./target-model/contexts/catalog.md),
[Syndication](./target-model/contexts/syndication.md), [CRM](./target-model/contexts/crm.md),
[Identity and access](./target-model/contexts/identity-and-access.md)). Every card ends with a status table.
The [roadmap](./target-model/roadmap.md) sets the order of modules, their milestones and the definition of done.

### [Engineering practices](./engineering/)

- [Module conventions](./engineering/module-conventions.md) — package layout, deployment unit, integration, Ecotone licence boundary, test tiers, CI.
- [Using a module](./engineering/using-a-module.md) — for an application that installs a module package: requirements, wiring, database, processes, integration.
- [Outbox](./engineering/outbox.md) — messages stored with the state write and forwarded to RabbitMQ.
- [Public events](./engineering/public-events.md) — naming, publishing, consuming and versioning events between modules.
- [Changing the HTTP API](./engineering/http-api-changes.md) — OpenAPI per module, compatible and breaking changes.
- [Timestamps and time zones](./engineering/timestamps.md) — UTC everywhere, `timestamptz`, injected clock.
- [Changing existing code](./engineering/changing-existing-code.md) — release scope, framing and scoping a change, small reversible steps, design moves, read models, concurrency, performance.
- [Parallel models and switching](./engineering/parallel-models-and-switching.md) — building a new model next to the old one, shadow comparison, switching, cleanup.
- [Testing guidelines](./engineering/testing-guidelines.md) — what makes a good test, choosing the level, anatomy, test doubles, infrastructure, techniques.

### [Modeling guidelines](./modeling/)

Principles, signals and anti-patterns of domain modeling, each ending with how ArchIM applies them.

1. [Source of truth and main questions](./modeling/01-source-of-truth-and-main-questions.md)
2. [Problem classes and tactics](./modeling/02-problem-classes-and-tactics.md)
3. [Consistency units and rule axes](./modeling/03-consistency-units-and-rule-axes.md)
4. [Events](./modeling/04-events.md)
5. [Context relationships and integration](./modeling/05-context-relationships-and-integration.md)
6. [Generics, mapping models, capability vs product](./modeling/06-generics-mapping-models-capability-vs-product.md)
7. [Dependency direction and the core](./modeling/07-dependency-direction-and-core.md)
8. [Hidden subdomains](./modeling/08-hidden-subdomains.md)
9. [Deep model, metamodel, policies](./modeling/09-deep-model-metamodel-policies.md)
10. [Comparing options, ADRs, reversibility](./modeling/10-comparing-options-adrs-reversibility.md)
11. [Architectural drivers and deployment units](./modeling/11-architectural-drivers-and-deployment-units.md)
12. [Read models, CQRS, temporal queries](./modeling/12-read-models-cqrs-temporal-queries.md)
13. [History, versioning, auditability](./modeling/13-history-versioning-auditability.md)
14. [Language and homonyms](./modeling/14-language-and-homonyms.md)
15. [Long-running processes and messaging](./modeling/15-long-running-processes-and-messaging.md)
16. [Testing strategy](./modeling/16-testing-strategy.md)
17. [Open questions](./modeling/open-questions.md)

### [Archetypes](./archetypes/README.md)

Generic models reused across domains (Party, Product, Ordering, Inventory, Pricing, rules, accounting, graphs, plan and
execution, qualifications), each with its principles and its status in ArchIM.

## Conventions

- Status legend in the target model: ✅ Implemented · 🟡 Partially implemented · ⬜ Not implemented yet.
- Code references are repository-relative paths (`packages/...`); they describe the code at the time of writing and may drift.
- The target model is a direction, not a commitment: modules are built in the order of the roadmap, and decisions are recorded in ADRs.
