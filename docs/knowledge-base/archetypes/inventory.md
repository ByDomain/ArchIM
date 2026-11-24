# Inventory

Inventory tracks produced instances of products and decides, under contention, whether a limited resource is still available to be used.

## Principles

- Availability is a decision made by the system, not a field on an entity.
- Inventory is for limited resources that are raced for — not for everything that has instances. A contract or a subscription is not an Inventory resource.
- Resource kinds: individual, pool, temporal, composite. Beware of false contention.
- A reservation is a thin published language over availability, not a decision-making entity. Authorization and fees belong to the process.
- A reservation is sometimes a soft lock on a "right to act" (an application, an edit, a context) rather than a lock on a countable resource.
- Inventory keeps its own projection of the product, built from events.
- Waiting queues have interchangeable policies.
- In Inventory, a fork is sometimes a sign of maturity.

## Anti-patterns

- A reservation hidden in an aggregate's status (for example an order status `PENDING` acting as a reservation).

## In ArchIM

**Status: not planned for the first releases.** A PIM describes products and offers; stock and availability stay in the customer's ERP or WMS. If availability has to be shown in the catalog, Catalog consumes it as an explicitly named copy (a projection of an external system), not as an Inventory model. See the [roadmap](../target-model/roadmap.md).
