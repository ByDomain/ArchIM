# Ordering

Generic module: turns an intent into a fulfillment request and coordinates it, but does not perform it. The order
line points at a product (a leaf product type or a package), a quantity, the specification the orderer chose, and the
price the orderer computed. Archetype: [Ordering](../../archetypes/ordering.md). Decisions:
[ADR 0006](../../../adr/0006-ordering-across-deployments.md).

## Main questions

- What is the state of the order and of its lines?
- Who takes part in the order, and in which role?
- Which process fulfils it, and how did it end (fulfilled, cancelled, failed)?

## Model

- `Order` is an event-sourced process aggregate (stream `ordering_order`). The stream keeps the original intent and
  every change: `OrderPlaced`, `OrderLineAdded` / `OrderLineRemoved` (with their reason), `OrderConfirmed`,
  `OrderCancelled`, `FulfillmentStateUpdated`, `OrderReachedFinalState`. Hand-written converters
  (`Infrastructure/Converter/OrderEventConverters`) store the events in the published shape of the values.
- Lines are added only to a draft; a line is removed from a draft or a confirmed order, from a confirmed one only with
  a reason. The lines of an order are unique by id: a line under the id of another line of the order is refused.
- Status: `DRAFT → CONFIRMED → PROCESSING → FULFILLED`, or `CANCELLED`. A failed order is a cancelled order with an
  `ERROR` issue; there is no separate failed status. `CLOSED` and `PENDING_ALLOCATION` are reserved.
- Fulfillment by process (`processId`):
  - a fulfiller in the same runtime implements `PublishedLanguage\Fulfillment\OrderServices` and is registered in
    `Fulfillment\OrderServicesLocator`; it is called synchronously on confirm and cancel;
  - a fulfiller in another deployment subscribes to `public.ordering.order_confirmed` / `order_cancelled` of its
    process and reports progress with the Distributed Bus command `ordering.update_fulfillment_state`
    (`Infrastructure/Distributed/FulfillmentStateReceiver`). A repeated report of the final state is ignored.
- Roles (`RoleInOrder`) are values. General roles are constants (`ORDERER`, `PAYER`, `RECEIVER`, `SENDER`, `SELLER`,
  `EXECUTOR`, `DELIVERY_CONTACT`, `PICKUP_AUTHORIZED`); roles of a process (for example `DEBTOR`, `RECEIVER_TO`) belong
  to the module that defines the process, with its `RoleValidationPolicy` registered per process in
  `RoleValidation\RoleValidationPolicyLocator` (order level and line level). Without a registration every role is
  allowed. `OrderLevelRolePolicy` / `OrderLineLevelRolePolicy` are the general rules of the archetype, ready to register.
- Reply address: `CreateOrder` takes an optional `ReplyTo` (`packages/messaging`). On the final state the order
  records `OrderReachedFinalState`; `OrderFinishedReplier` sends `OrderFinished { orderId, processId, status, issues,
  context }` from the durable `ordering.replies` channel: through the command bus with `aggregate.id` in the same deployment,
  or as JSON over the Distributed Bus with `reply.target.*` headers to another one. A fulfilled order that is cancelled
  later does not reply again.
- Price snapshot only (`PublishedLanguage\Pricing`): `NotPricedYet`, `CalculatedPricing`, `EstimatedPricing`,
  `ArbitraryPricing`, with a `PriceBreakdown` whose role and attributes are recorded, never interpreted. A priced
  snapshot carries `pricedAt`, the moment the price comes from: the price agreed then holds even if the pricing rules
  change. Ordering computes no totals.
- Queries across orders read `Infrastructure/ReadModel/OrdersProjection`, a synchronous projection of the order stream
  (table `ordering_orders`, JSONB with GIN indexes), written in the command's transaction. It keeps the issues the
  fulfiller reported with the last progress, so that an order is read as it stands, a failed one with its error.
- No dependency on Party or Product: parties are snapshots (`PartySnapshot` with a text `partyId`, addresses,
  identifiers), the product is a text `productId`.

## Published language

- Commands: `CreateOrder`, `AddLine` / `RemoveLine` (with an optional `reason`, required to remove a line of a
  confirmed order), confirm, cancel, `UpdateFulfillmentState`; gateway `OrderGateway`
  (`#[DbalTransaction]`), returning only published types (`OrderState`, `OrderLine`, `OrderParties`).
- Queries across orders: gateway `OrderQueriesGateway` — `HasOrderFor` (a party in an order-level role, processes,
  statuses), `HasActiveOrderFor` (a line attribute in an active order of the processes), `LineSpecificationsForParty`,
  an order as it stands (`order`, an `OrderSummary`: process, status, issues, parties, lines) and orders found by a
  party, its role, their process and status (`FindOrders`). Line-level parties do not count.
- Outgoing command: `OrderFinished` to the orderer's `ReplyTo`.
- SPI: `Fulfillment\OrderServices`, `Fulfillment\RoleValidationPolicy`.
- Public events: `public.ordering.order_confirmed` (process, parties, lines), `public.ordering.order_line_removed`
  (a line removed from a confirmed order, with the reason), `public.ordering.order_cancelled` (process, whether
  fulfillment had started). `id` is the order id, `version` the stream version of the source event.
- Distributed Bus command accepted: `ordering.update_fulfillment_state` `{orderId, status, issues}`.
- JSON schemas, with examples, in `packages/ordering-contract`: `schema/public-event/public.ordering.*.json` and
  `schema/distributed/` (`ordering.update_fulfillment_state.json`, `ordering.order_finished.json`, `issue.json`).

## Dependencies

`packages/common` (`Quantity`, `Money`) and `packages/messaging` (outbox, `ReplyTo`). No other ArchIM module.
Orderers and fulfillers depend on Ordering's published language in its deployment, or on its public events and
Distributed Bus commands across deployments.

## Status

| Assumption | Status |
|---|---|
| `Order` state machine with fulfillment by process, local SPI and public events | ✅ |
| Roles as values, policies per process at order and line level | ✅ |
| Reply address (`ReplyTo`, `OrderFinished`) in the same deployment and across deployments | ✅ verified on RabbitMQ (`ReplyOverDistributedBusIntegrationTest`) |
| Price snapshot in the published language, `Money` in `common` | ✅ |
| Event-sourced order: stream, projection row, public event and reply outbox rows in one transaction | ✅ verified on PostgreSQL (`OrderEventStoreIntegrationTest`) |
| History of changes after placement, with reasons; a removed line of a confirmed order published (`order_line_removed`) | ✅ |
| Moment of pricing (`pricedAt`) in the price snapshot | ✅ |
| Queries across orders (has an order for a party / role / process, active order for a line attribute, line specifications for a party) | ✅ `OrderQueriesGateway`, answered by `Infrastructure/ReadModel/DbalOrderQueries` from `OrdersProjection` (GIN indexes); verified on PostgreSQL |
| HTTP API with OpenAPI definition (`/ordering/v1`, `ordering-contract/api/openapi.yaml`), migrations of the projection table, permissions (`ordering.view`, `ordering.order`) | ✅ `ordering-symfony-bundle`, Behat scenarios (phase 11d, part 5a) |
| Runtime package, deployment unit | 🟡 phase 11d, part 5b: `ordering-app`, its own deployment with no local fulfiller, smoke-tested after Access with a fulfiller of another deployment through the broker; published images come with phase 11g |
| JSON schemas of public events (`packages/ordering-contract/schema/public-event/`) and of `OrderFinished` / `ordering.update_fulfillment_state` (`schema/distributed/`) | ✅ contract tests from both sides (`ContractTest`) |
| Remote flow (confirm, fulfil, fail, reply) tested end to end on RabbitMQ | ✅ `RemoteFulfillmentFlowIntegrationTest` |

## Decisions

- No business date on order transitions (2026-11-25). Ordering is an orchestration model: orders are placed by
  business models (the orderers), which keep the business dates of their own facts; Ordering records when it
  coordinated something. An event's time is the time of the change (`public.occurredAt`). The only business time is the
  moment of pricing (`pricedAt`), a decision of the orderer carried in the snapshot.
- Event sourcing (2026-11-25, [ADR 0006](../../../adr/0006-ordering-across-deployments.md)): the order must keep its
  history after it is placed — what was ordered, what changed, when and why — and the stream is that history.

- Over HTTP (2026-12-15), an order is placed by a `PUT` under the id the client chose, with its process, its parties
  and its first lines; again, with the same process and parties and lines it holds as sent, it changes nothing, and
  anything else is a conflict. Its lines change one by one under their own paths (`PUT` adds one to a draft, `DELETE`
  removes one), a line never changed but removed and another added; confirmation and cancellation are resources of
  their own (`PUT`). Parties and lines are sent in the shapes Ordering publishes them in. A fulfillment's progress is
  reported over the Distributed Bus only: a fulfiller is another module, never a client of the API.

## Open points

- None.
