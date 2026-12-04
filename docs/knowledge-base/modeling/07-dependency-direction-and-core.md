# Dependency direction, core, single point of failure

The core should be upstream of everything else, and the specific should depend on the generic — never the other way round.

## Principles

- The core should not be downstream of other contexts; it should be upstream with an OHS and a Published Language.
- The core may use a stable OHS of a generic. If the API is not stable — use an ACL or Customer-Supplier.
- When two OHS contexts would have to conform to each other, the solution is a third, superior module.
- The specific depends on the generic, not the other way round: a product model is built on top of a generic and delegates the rule to it.
- A change that gives a module with no outgoing dependencies (a registry) a new dependency should be an explicit decision.

## Signals

- Every requirement ends up integrating many models and tasks in many teams' backlogs — the boundaries came out wrong.
- The core keeps waiting for the APIs of supporting modules.
- A "sun" module on the diagram (everything depends on it) — a single point of failure.
- Bidirectional dependencies, anti-requirements, SLA dropping with the number of interactions.
- Every model is an integrator — a red light (one integrator is normal for its problem class).

## In ArchIM

- Party and Product have no outgoing dependencies on other ArchIM modules. The parties behind a product (manufacturer, brand owner) live in Product attribution, which depends on both and consumes their public events asynchronously ([ADR 0021](../../adr/0021-product-attribution-module.md)). Party never depends on Product: product identifiers in capability scopes are plain values.
- Catalog depends on Product (and on Party for the names of parties, and on Product attribution for the parties behind a product, where that module runs); CRM depends on Party (and on Catalog or Product when an opportunity names what is offered). No module depends on CRM.
