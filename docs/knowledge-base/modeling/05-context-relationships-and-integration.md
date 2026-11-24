# Context relationships and integration

Integration decisions start with who conforms to whom; intent, style and tooling come later.

## Principles

- Make integration decisions in this order: who conforms to whom → intent (command, query, event) → style (in-process, RPC, messaging) → tool. Most mistakes happen at the first level.
- Strategies: Conformist, Anticorruption Layer, Shared Kernel, Partnership, Customer-Supplier, Open-Host Service, Published Language, Separate Ways. Customer-Supplier and Conformist are one-way dependencies, Partnership is two-way.
- An ACL is a crumple zone: it protects from foreign structures, but not always from duplicated logic.
- Capability modules are in an Open-Host Service relationship — they impose their model. Process and product modules orchestrate.
- A Published Language is a process-level model; it does not have to be the model of any of the contexts.
- A specific context conforms to a generic one and calls its command; it does not send events to the generic one, because then the generic would have to conform to something specific.
- A read model does not force conformism on other contexts ("change your status for me"); it listens to their events in their language and translates them into its own.
- Integration through the database or replication (CDC, event-carried state) is fine as an explicit copy of data (a cache), with no rules.
- The context map is the most important artifact: relationships, main questions, commands, events, views, vocabulary, problem class, test strategy. Architectural decisions are made at the map.
- Replacing a query with an event removes temporal coupling but not logical coupling. Inverting a dependency through an event changes only the physical direction of data flow.
- A Shared Kernel requires tight coordination.

## Signals

- Nobody decided who conforms to whom — the cause of most integration problems.
- An "upstream through the ticket tracker" team — a dysfunctional Customer-Supplier.
- Modules look into each other's databases.

## Anti-patterns

- A shared artificial third entity for two contexts — mutual dependency and unclear ownership of changes.
- Queries (SQL reports) on domain model tables — they break with every model change.
- A library with a stateful model — a Shared Kernel without history.

## In ArchIM

- ArchIM decides conformance first, as recorded on the [context map](../target-model/README.md#context-map): Party and Product are generic upstreams with an Open-Host Service and a Published Language; Catalog and CRM are downstream and conform to them or translate through an ACL.
- Modules integrate only through HTTP APIs (queries, commands from outside) and public events over AMQP with an outbox; there are no shared tables or streams between modules, because each module is deployed on its own.
- Integrations with customers' systems (e-commerce platforms, ERPs, marketplaces) are ACLs in a dedicated integration module, never inside Party or Product.
