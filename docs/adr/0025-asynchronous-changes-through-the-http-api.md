# 0025. Asynchronous changes through the HTTP API

- Status: Proposed
- Date: 2026-12-10

## Context

A module's HTTP API changes its data synchronously: a request runs the command through the module's gateway, in a
transaction of its own, and the answer says what happened (`201`, `200`, `204`, `409`, `422`). The projections the API
reads are updated in the same transaction, so what a client changed it can read right after.

Several of a module's aggregates hold everything of one kind for a party: Party's `Capabilities`, `Addresses` and the
party itself (roles, registered identifiers, names, personal data). Two requests changing one party at once both load
the same version, and the event store refuses the one that stores second with a `ConcurrencyException`. Every change of
the API is safe to repeat, so the API carries such a change out again, up to three attempts, each in a transaction of
its own that sees what the other request did; when every attempt is refused, the request is answered `409 conflict`,
to be repeated (`ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange`, [HTTP API
changes](../knowledge-base/engineering/http-api-changes.md#errors)). Concurrent changes of one party are rare, so this
is enough for now.

Taking changes asynchronously was considered: the API accepts a command, answers `202 Accepted` with the address of the
request, and a consumer carries it out.

## Options

1. **Synchronous, retried (today).** Simple for clients, read-your-writes, one transaction per attempt. Under heavy
   concurrent writes to one aggregate the attempts may run out (`409`).
2. **Asynchronous commands.** The API answers `202` with a request id; the client learns the outcome from a resource of
   the request (`GET …/requests/{id}`) or from a notification pushed to it (webhook, server-sent events), and reads its
   change only once the projections caught up. Retries with back-off and a dead letter queue come from the messaging.
   Concurrency does not go away: with more than one consumer, two commands of one party still meet in one aggregate. It
   goes away only with one consumer (its throughput is the module's), or with commands of one party routed to one
   consumer, which Ecotone offers only with Kafka partitioning among its Enterprise features ([ADR
   0002](./0002-ecotone-open-source-first.md)).
3. **Both.** The synchronous API stays; long-running or bulk changes (an import of many parties) get asynchronous
   endpoints of their own, with the request resource and notifications.

## Decision

Not taken yet. The synchronous API with retries (option 1) stays until a need for asynchronous changes appears, such as
bulk imports, changes too long for a request, or concurrent writes to one aggregate the retries cannot absorb. Option 3
is then the expected direction: asynchronous endpoints next to the synchronous ones, not instead of them.

## Consequences

- Option 1 keeps the contract every module's API has today; nothing changes for clients.
- Option 3 adds to the published language: a request resource (its states and outcome as problem details), the
  notification channel and its subscriptions, and the guarantee of delivery. Every change of the asynchronous endpoints
  must stay safe to repeat, as the synchronous ones are.
- Moving an existing endpoint to `202` is a breaking change of its version ([HTTP API
  changes](../knowledge-base/engineering/http-api-changes.md)).
