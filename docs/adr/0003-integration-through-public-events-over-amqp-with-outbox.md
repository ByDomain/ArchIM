# 0003. Integration through public events over AMQP with an outbox

- Status: Accepted
- Date: 2026-11-24

## Context

Modules are deployed separately ([0001](./0001-monorepo-with-separately-deployable-modules.md)). They need to react
to each other's facts without temporal coupling, and a fact must not be lost or invented when a broker or a database
fails.

## Decision

- Every module exposes an HTTP API for synchronous access by user interfaces, external systems and other modules.
- Modules communicate asynchronously over AMQP (RabbitMQ) only through public events of the owner
  ([public events](../knowledge-base/engineering/public-events.md)).
- Publication goes through a transactional outbox in the owner's database
  ([outbox](../knowledge-base/engineering/outbox.md)); consumers deduplicate on a stable event id and are idempotent
  on `(id, version)`.

## Consequences

- At-least-once delivery and no global ordering; consumers compare versions.
- Each module runs an outbox forwarder process in addition to its API and consumers.
- Public events are versioned contracts with JSON schemas owned by the publisher.

## Next evolution step

Verified on 2026-11-24 in the foundation spike ([outbox](../knowledge-base/engineering/outbox.md#testing)):
the plain Distributed Bus is free, and the event store and the outbox share one transaction. Implemented on the same
day in `packages/messaging` (`PublicEventOutbox`, `OutboxConfig`); Party translates its private events into public
events through it. Next: Party's runtime package runs the forwarder ([roadmap](../knowledge-base/target-model/roadmap.md), phase 1).
