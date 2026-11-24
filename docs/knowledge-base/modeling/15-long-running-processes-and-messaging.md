# Long-running processes, orchestration, message delivery

Processes change while the models they coordinate stay stable; orchestration is chosen deliberately, and every message crossing a boundary assumes at-least-once delivery.

## Principles

- Questions that decide on orchestration: does the process require ordering, atomicity, monitoring; how often does it change; does it need versioning; are there oppressive events; where does the next-step logic live. Every firm "yes" argues for orchestration.
- A process manager computes the next step of a process; a saga ensures the atomicity of a process through compensation.
- A stateful saga is split into a part that computes the next step (unit-tested) and a dispatcher (procedural integration).
- A step that is an integral part of the process is placed in the process class, not behind an event.
- A lot of process logic is still an integration problem (integration plus data transformation), not an aggregate.
- Superior process domains hold the state and stages of a process above the generics; processes change, while the models the coordinators call are stable.
- When, with many inputs and outputs, the upstream side cannot be determined, you need a Published Language or an additional orchestrating subdomain.
- Distributed integration does not give exactly-once. Consumers must be resilient to duplicates and ordering (idempotency). An outbox ensures a message leaves only together with the state write.
- A command goes through the source of truth; a consumer by definition receives stale data.

## Signals

- Insistent reliance on event ordering — wrong architectural boundaries.
- A chain of events across modules that ends in coordinating APIs and deployments — the choreography anti-pattern.
- SLA drivers pushing towards choreography — risk of a distributed monolith (models leak between contexts).

## In ArchIM

- Communication between modules is asynchronous over AMQP (RabbitMQ) with an [outbox](../engineering/outbox.md) on the publishing side and deduplication plus idempotency on the consuming side.
- Long-running processes (lead qualification, publication of a product to channels) are Ecotone sagas in the module that owns the process. The Ecotone Orchestrator is an Enterprise feature and is not used until the licence is adopted ([ADR 0002](../../adr/0002-ecotone-open-source-first.md)).
