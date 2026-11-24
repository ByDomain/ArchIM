# 0006. Ordering across deployments

- Status: Accepted
- Date: 2026-11-24

## Context

The Ordering archetype is commonly built for a single application: fulfillment through an in-process SPI
(`OrderServices`, called synchronously on confirmation), orders stored with an ORM, and a reply to the orderer
(`OrderFinished`) addressed by `aggregate.id` over a channel of the same application. ArchIM also wants the SPI and the
fulfiller types in the published language, roles as values with per-process catalogues, and a reply address.

In ArchIM every module is a separate deployment (principle 1). A fulfiller (for example a service partner process in
CRM) and an orderer usually run in other deployments than Ordering. ArchIM has no ORM.

## Options

Fulfillment:

1. **In-process SPI only**: the fulfiller must share the runtime with Ordering.
2. **Messages only**: Ordering publishes the confirmed order, fulfillers report back over the Distributed Bus.
3. **Both**: the SPI stays for a fulfiller in the same runtime; every confirmation and cancellation is also published.

Persistence: event sourcing (as Party), a state-stored aggregate with an own DBAL repository, Doctrine ORM.

## Decision

- **Fulfillment, option 3.** `OrderServices` and `RoleValidationPolicy` are SPIs in `Ordering\PublishedLanguage\Fulfillment`,
  registered per process id; a process without a local fulfiller gets none. Ordering always publishes
  `public.ordering.order_confirmed` (with parties and lines, so a fulfiller does not call back) and
  `public.ordering.order_cancelled`. A fulfiller in another deployment reports progress with the Distributed Bus command
  `ordering.update_fulfillment_state` (JSON) to the `ordering` service; a repeated report of the final state is ignored.
- **Reply address with a service.** `ByDomain\ArchIM\Messaging\Reply\ReplyTo { routingKey, target, context, service }`.
  Without `service` the reply goes through the command bus with `aggregate.id = target`; with it, over the Distributed
  Bus as JSON. The Distributed Bus drops `aggregate.id` (verified on RabbitMQ), so `target` travels as flat
  `reply.target.<name>` headers and the recipient maps them with `identifierMetadataMapping`; it receives the payload
  as an array, like a public event consumer. Replies leave from the durable `ordering.replies` channel (DBAL outbox in front of
  AMQP), after the order's transaction committed.
- **Persistence: event sourcing** (decided 2026-11-25, replacing a state-stored aggregate with a DBAL document
  repository). An order must keep its history after it is placed: changes must not overwrite the original intent, and
  it must be clear what was ordered, what changed, when and why. In an event-sourced `Order` the stream is that
  history (`OrderPlaced`, `OrderLineAdded` / `OrderLineRemoved` with their reason, `OrderConfirmed`, `OrderCancelled`,
  `FulfillmentStateUpdated`, `OrderReachedFinalState`); a change log next to a stored state would only copy it. The
  version of a public event is the stream version of its source event. Event converters are hand-written, as for Party.
- **Queries across orders** are answered from `OrdersProjection` (a `ProjectionV2` over the order stream, free in
  Ecotone 1.328 without partitioning, streaming or polling): it runs synchronously in the command's transaction, so the
  answers are consistent with the orders, and it can be rebuilt from the stream.
- **No business date on transitions.** Ordering orchestrates fulfillment for business models, which keep the business
  dates of their own facts. Commands carry no business date; an event's time is the time of the change
  (`public.occurredAt`). The only business time is the moment of pricing (`pricedAt`) in the price snapshot: the price
  agreed then holds even if the pricing rules change (decided 2026-11-25).
- **No dependency on Party or Product.** Parties are snapshots with a text `partyId`, the product a text `productId`;
  the price is a snapshot in Ordering's published language (role and attributes of a component are plain values),
  `Money` is in `common`.

## Consequences

- A fulfiller can move between the Ordering runtime and its own deployment without changes in Ordering.
- Gateway calls (`#[BusinessMethod]`) are not covered by `withTransactionOnCommandBus`; every gateway carries
  `#[DbalTransaction]` (found while testing Ordering on PostgreSQL; Party's gateways fixed as well).
- A line of a confirmed order is removed only with a reason, and the fulfiller learns it from
  `public.ordering.order_line_removed`; changes of a draft are kept in the stream but not published.
- The read table of the queries is a projection: its schema is created by the projection's initialization and it can
  be rebuilt from the order stream.

## Next evolution step

A fulfiller in another module as the first real consumer of `order_confirmed` and `order_line_removed`; the HTTP API
and the runtime package come with [runtime and deployment](../knowledge-base/target-model/roadmap.md#runtime-and-deployment).
