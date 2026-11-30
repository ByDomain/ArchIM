# 0010. Initial state of a new consumer of public events

- Status: Accepted
- Date: 2026-11-30

## Context

Modules integrate through the owner's public events, forwarded from its outbox over the Distributed Bus
([ADR 0003](./0003-integration-through-public-events-over-amqp-with-outbox.md)). An event no queue is bound for is
dropped ([outbox](../knowledge-base/engineering/outbox.md#guarantees)): publish-subscribe without subscribers is not a
failure. A consumer therefore knows only what was published after its queue was bound to the owner's events.

That is enough when every consumer is deployed before the owner first publishes. It is not enough for a module added to
an installation that already holds data:

- Product's known parties (phase 2c) are fed by Party's registrations. In an installation where Party already holds
  parties, every link to an earlier party is rejected for good
  ([ADR 0005](./0005-product-references-parties.md#implementation)).
- Catalog (phase 3) needs every published definition, relationship and product–party link, and the names of the
  parties behind them.
- CRM (phase 4) needs every party.

The outbox documentation says that a consumer deployed later builds its initial state from the owner's HTTP API. No
module has an HTTP API until the runtime is built ([roadmap](../knowledge-base/target-model/roadmap.md#runtime-and-deployment)),
and an API answers with current state in shapes of its own, not with the events a consumer already handles.

Constraints:

- only Ecotone features under the Apache-2.0 licence ([ADR 0002](./0002-ecotone-open-source-first.md));
- erased personal data must not come back ([ADR 0008](./0008-erasure-of-personal-data-by-crypto-shredding.md));
- consumers that already run must not be disturbed: some public events start work (Ordering's
  `public.ordering.order_confirmed` starts fulfillment), so replaying them to every subscriber would repeat it.

## Options

1. **Deployment order only.** Every consumer and its queue binding are deployed before the owner's first publication.
   Nothing to build, but it does not help a module added later, which is the normal way an installation grows.
2. **The consumer pulls the current state from the owner's HTTP API.** Works once the runtime exists. Every owner needs
   list endpoints for everything any consumer needs, every consumer a second mapping besides its event handlers, and
   the seam between the pulled state and the events that arrive meanwhile must be handled per consumer. Not available
   in the library phases.
3. **A broker that keeps every public event** (RabbitMQ Streams, Kafka), read from the start by a new consumer.
   Changes the infrastructure decided in ADR 0003, and keeps personal data in plain text for as long as the log is
   retained, against ADR 0008.
4. **The owner re-publishes its history to one consumer on request.** The owner reads its own event streams, translates
   the events with its existing translators into the same public events, and sends them only to the requesting
   module. The public event id is derived from the event name, the fact and its version (`PublicEventId`), so a
   re-published event carries the id of the original. The consumer receives them with the handlers it already has.

## Decision

Option 4, with option 1 kept as the deployment rule for consumers that exist when the owner first publishes.

- **What is re-published.** The history of the owner's streams, in stream order, translated by the owner's translators.
  Erased personal data is read as erased by the owner's converters, so it comes out erased, and
  `public.party.personal_data_erased` is re-published with the rest. The owner lists which public events may be
  re-published: facts that build state (registrations, published versions, relationships, links). Events that start
  work (Ordering's process events) are not on that list.
- **To whom.** Only to the requesting module: the owner sends each event as a command over the Distributed Bus to the
  consumer's service name (`DistributedBus::sendCommand`, Apache-2.0, as `ReplySender` and Ordering already use), with
  the payload and the `public.*` headers of the public event. Other subscribers receive nothing.
- **How it is received.** Each consumer has one receiver of re-published events. It republishes the event on its own
  event bus under the public name, with the original headers, so the event reaches the same handlers as a live one.
  Deduplication by `public.eventId` and the comparison of versions the consumers already do make a re-published event
  that was handled before harmless, and an older version arriving after a newer live one is ignored.
- **Who starts it.** An operator, as a post-deploy step of the new consumer (listed in its release notes,
  [definition of done](../knowledge-base/target-model/roadmap.md#definition-of-done-for-a-module)): a console command
  of the owner's runtime naming the consumer and the public events it needs. In the library phases the same entry point
  is a gateway of the owner, used by the integration tests. A request sent by the consumer over the bus is a later
  step.
- **How it runs.** Re-publication goes through the owner's outbox, on a durable channel of its own, one message per
  event, so a failure is retried without restarting it and live publication is not blocked.

## Consequences

- A module can join an installation that already holds data, in the library phases as well as later.
- Product's backfill of known parties ([ADR 0005](./0005-product-references-parties.md#implementation)) becomes a
  re-publication of Party's registrations to Product; the workaround of leaving `PartyKnown` out is no longer needed.
- No new contract: consumers handle the events and schemas they already know. The owner gains one gateway and one
  console command; each consumer one receiver.
- Every consumer must tolerate the full history of what it subscribes to: older versions, facts that were later
  invalidated, parties later erased. The outbox already requires this (at-least-once, no ordering across retries).
- A long history takes time to re-publish. A consumer that needs only current state still processes every version.
- The list of re-publishable events is part of the owner's published language and is kept with its schemas.
- `sendCommand` to a named service is already covered by the integration tests of `ReplySender` and of Ordering's
  remote flow; re-publication adds a test on RabbitMQ with the original `public.*` headers and the consumer's
  deduplication.
- The sentence in the outbox documentation about building the initial state from the HTTP API is replaced by a link
  to this ADR.

## Next evolution step

- A request for re-publication sent by the consumer itself over the Distributed Bus, so that a deployment can start it.
- If histories grow too long, a snapshot: the owner publishes the current state of each fact as one event of a new,
  versioned schema, instead of its history.
- Once HTTP APIs exist, option 2 stays possible for a consumer that needs a small part of the current state.

## Implementation

2026-11-30, in Messaging, Party and Product
([public events](../knowledge-base/engineering/public-events.md#re-publication-to-a-new-consumer)):

- `Messaging\Republication`: `RepublicationGateway::republish(RepublishPublicEvents)` (consumer service name, public
  names) on the owner; `PublicEventRepublication` reads the streams of the owner's `RepublishableHistory` page by page
  (by `_position`), translates each stored event with the owner's live translator (`HistoryTranslation`, which calls
  the translator's handlers with a collecting `EventBus`) and stores each requested public event in the outbox channel
  `archim.republication` (`OutboxConfig::REPUBLICATION`, retried for ever like the public event outbox); its forwarder
  sends it with `DistributedBus::sendCommand` to the consumer's service. `RepublishedPublicEventReceiver`, loaded in
  every consumer deployment, publishes it on the local bus under its public name with its public headers.
- The list of re-publishable events is `PublishedLanguage\RepublishablePublicEvents` of the owner, kept equal to its
  schemas by `ContractTest`: every public event of Party and of Product builds state. The history is
  `Infrastructure\PublicEvent\PartyHistory` (party, addresses, capabilities, relationships) and `ProductHistory`
  (definitions, relationships, links). Ordering provides none.
- The owner first sends the consumer a probe over the Distributed Bus; when RabbitMQ returns it as unroutable (the
  consumer is not running yet, or the name is wrong) the re-publication fails with `ConsumerNotDeployed` and stores
  nothing, since the outbox would retry every event of the history for ever.
- A person erased while their events wait in the republication outbox has them sent as stored, followed by
  `personal_data_erased`: the same window as for the live outbox.
- The whole re-publication is one transaction on the owner's side, one message per public event. A history too large
  for that is the snapshot of the next evolution step.
- The console command is part of the runtime packages, not written yet; until then the gateway is the entry point.
- Tests: `HistoryTranslationTest` (also the shape of translator handlers), `RepublicationIntegrationTest` (a consumer
  deployed later receives the history over RabbitMQ with the original ids, another subscriber nothing, a repeated
  re-publication is deduplicated, a consumer that is not deployed fails at once and leaves the outbox empty),
  `PartyRepublicationIntegrationTest` (Party's history equals its live publication, erased data erased),
  `ProductRepublicationIntegrationTest` (Product's history; Party's registrations re-published to Product become known
  parties once).
