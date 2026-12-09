# Outbox

Every message that leaves a module — a public event for other modules, or an asynchronous step of the module's own
process that must not be lost — goes through a transactional outbox: it is first stored in the module's database, in
the same transaction as the state change, and only then forwarded to RabbitMQ by a separate process. A broker
failure does not lose a message whose state write was committed, and a rolled-back write leaves no message.

The decision is recorded in [ADR 0003](../../adr/0003-integration-through-public-events-over-amqp-with-outbox.md).
The mechanism uses only Ecotone features available under the Apache-2.0 licence
([ADR 0002](../../adr/0002-ecotone-open-source-first.md)).

## How it works

The mechanism lives in `packages/messaging` (`ArchIM\Messaging`), shared by every module. For a module
publishing public events:

```
command handler / aggregate
   │  private event (event store)                                        ┐
   ▼                                                                     │
translator (Infrastructure/PublicEvent) ── EventBus::publish(PublicEvent) │ one DBAL transaction
   ▼                                                                     │
PublicEventOutbox::store ── JSON + public.* headers ──▶ archim.public_events (DBAL channel), row in `enqueue`
                                   │
                                   ▼  process: ecotone:run archim.public_events
                     PublicEventOutbox::forward ── DistributedBus::publishEvent() ──▶ RabbitMQ `ecotone.distributed`
                                                                                         │
                                   ┌─────────────────────────────────────────────────────┘
                                   ▼  (other deployment)
                     consumer: #[Distributed] #[EventHandler('public.party.…')]
```

- `PublicEventOutbox::store` handles every `PublicEvent` synchronously, inside the command transaction. It serialises
  the event to its JSON contract (`PublicEventPayload`), computes the `public.*` headers and sends the JSON to the
  DBAL channel `OutboxConfig::CHANNEL` (`archim.public_events`). The stored message is a string, so the owner needs
  no converter per public event, and the stored message is already what consumers receive.
- With `DbalConfiguration::withTransactionOnCommandBus(true)` (Ecotone's default) the command handler, the event
  store append and the insert into `enqueue` share one transaction on the same connection: the message exists only if
  the write committed.
- `PublicEventOutbox::forward` consumes the channel (`bin/console ecotone:run archim.public_events`) and publishes the
  event with the Distributed Bus under its public name. Forwarding is the only code that talks to RabbitMQ on the
  publishing side.
- Every module has its own database, so the channel name is the same in every deployment and its rows stay in the
  module's own `enqueue` table. The runtime package loads `OutboxConfig` (a `#[ServiceContext]`); tests add
  `OutboxConfig::extensionObjects()` themselves.
- The transaction covers the command bus. A `#[BusinessMethod]` gateway does not go through it: every gateway carries
  `#[DbalTransaction]`, otherwise the state and the outbox row are written in separate transactions
  (`OrderEventStoreIntegrationTest` fails without it). Own database code in the transaction (a projection, a query
  service) must use the very `DbalConnectionFactory` service Ecotone uses: the shared connection is cached per factory
  instance, and another instance writes outside the transaction.
- A module's own asynchronous work that must not lose a message (for example a reply to an orderer, Ordering's
  `ordering.replies` channel, or to the sender of a command, Party's `party.replies`) uses
  `OutboxConfig::durable('<channel>')`: a DBAL channel `<channel>_dbal` combined in front of the module's channel
  under its name (`CombinedMessageChannel`, Apache-2.0 in Ecotone 1.328), so handlers keep
  `#[Asynchronous('<channel>')]` and the message reaches `<channel>` only after the transaction committed.

## Guarantees

- **Atomic with the state write.** The outbox row is written in the same transaction as the state. Keep the
  publishing handler inside the command bus transaction; do not publish public events from a handler that runs after
  the commit.
- **Every message survives a broker failure.** A channel that only forwards to the broker (`archim.public_events`,
  `archim.republication`, a durable `<channel>_dbal`, CRM's `crm.party_commands`) fails almost only while the broker
  is down: its message stays in `enqueue` and is retried for ever, every 30 seconds, and never goes to the dead letter
  (`OutboxConfig::FORWARDING_ERROR_CHANNEL`, set on these channels by `OutboxConfig`, on a module's own with
  `OutboxConfig::forwarding()`). A message that can never be forwarded is therefore retried for ever too; it is found
  by its retry number in `enqueue` (see [operations](#operations)).
- **A failing handler ends in the dead letter.** A message of any other asynchronous channel (a module's
  `product_attribution.party_events`, `product.housekeeping`, …) whose handler fails is retried five times, after
  1 s, 4 s, 16 s, 64 s and 256 s, and then stored in the DBAL dead letter (`ecotone:deadletter:list`,
  `ecotone:deadletter:show`, `ecotone:deadletter:replay`, `ecotone:deadletter:replayAll`;
  `Recoverability\ErrorHandlingConfig`). This takes effect only when the application's default error channel is
  `ErrorHandlingConfig::ERROR_CHANNEL` (`ecotone.defaultErrorChannel: errorChannel` in Symfony): without it Ecotone
  resends a failing message for ever, with no delay and no dead letter. Only Ecotone's global error handling is used,
  since a policy per handler needs the Enterprise licence. The same default error channel covers the Distributed Bus
  consumer of a deployment: a failure there (for example the module's database down while a public event is handed to
  the module's own channel) is retried with delays on the AMQP channel and then dead-lettered; this is assumed, not yet
  covered by a test.
- **Retry templates in Ecotone 1.328.** A maximum delay (`exponentialBackoffWithMaxDelay()`) does not cap the delay:
  a retry whose delay would exceed it is not made at all. Without a dead letter the message then falls back to the
  channel's resend, with no delay. ArchIM therefore uses a fixed delay for forwarding and a growing one with a limit
  of attempts elsewhere (`RetryPoliciesTest`); re-check this on every Ecotone upgrade.
- **At-least-once delivery.** A message can be forwarded twice (forwarded, then the process fails before the row is
  removed). Consumers must tolerate duplicates: `#[Deduplicated]` on a stable key (for public events the
  `public.eventId` header) and natural idempotency on `(id, version)`, because deduplication entries expire (seven
  days by default).
- **An event nobody subscribes to is dropped.** The Distributed Bus publishes with publisher confirms and the
  mandatory flag (not configurable in ecotone/amqp 1.328), so RabbitMQ returns an event no queue is bound for. The
  forwarder treats that return (reply code 312) as delivered: publish-subscribe without subscribers is not a failure,
  and a consumer deployed later gets the owner's history re-published to it
  ([ADR 0010](../../adr/0010-initial-state-of-a-new-consumer-of-public-events.md)). Every other failure stays in the
  outbox. The check depends on Ecotone's exception message; re-check it on every Ecotone upgrade (the integration test
  covers it).
- **No ordering across retries.** A message whose forward failed is retried later, so messages sent after it may
  arrive first. Consumers compare versions instead of relying on order.

## Operations

- **Forwarding process.** Each module runs `ecotone:run archim.public_events` next to its HTTP API, and
  `ecotone:run archim.republication` (re-publication to a new consumer, ADR 0010) and `ecotone:run <channel>_dbal` for
  each durable channel of its own. If it is not running, or the broker is down,
  nothing is lost, but messages pile up:

  ```sql
  SELECT queue, count(*) FROM enqueue GROUP BY queue;
  ```

  A retried message is stored again as a new row, so its age does not show; its `ecotone_retry_number` header (in the
  `properties` column) does. The broker being down shows as every row of `archim.public_events` retried; a single
  message that can never be forwarded shows as one row with a growing retry number while newer ones leave, with
  repeated "Retrying message" entries in the log:

  ```sql
  SELECT queue, id, (properties::jsonb ->> 'ecotone_retry_number')::int AS retries
  FROM enqueue WHERE properties::jsonb ? 'ecotone_retry_number' ORDER BY retries DESC;
  ```

- **Re-publication.** A re-publication to a new consumer (ADR 0010) is started once the consumer's deployment runs;
  it fails at once for a consumer that is not deployed. One that has to be stopped while its events are still in the
  outbox is cleared with `DELETE FROM enqueue WHERE queue = 'archim.republication';` and can be started again later:
  the consumer deduplicates what it already received.
- **Configuration.** The runtime package loads `ArchIM\Messaging\Outbox` and
  `ArchIM\Messaging\Recoverability` and sets the default error channel (see the guarantees above).
- **Dead letter.** Messages in the dead letter are checked after every deployment and on alert
  (`ecotone:deadletter:list`), and replayed once their cause is fixed.
- **Tables.** `enqueue`, `ecotone_deduplication` and the dead letter's `ecotone_error_messages` are created by
  Ecotone. They belong to the kernel, shared by its modules ([ADR
  0024](../../adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)): create them on every deployment with
  `ecotone:migration:database:setup --initialize=true` (idempotent), so that a first transaction does not create them
  lazily (PostgreSQL would roll the `CREATE TABLE` back together with a rolled-back transaction).
- **Deduplication cleanup.** Expired entries of `ecotone_deduplication` are removed periodically
  (`ecotone:deduplication:remove-expired-messages`), scheduled per module.

## Testing

- The domain is tested with Ecotone Lite and in-memory channels (`ArchIM\Testing\FlowTestSupportMother` in
  `packages/testing` skips the asynchronous and AMQP packages by default). Module tests do not load
  `ArchIM\Messaging`, so translated public events stay visible in `getRecordedEvents()`; aggregate tests assert only
  private events.
- `packages/messaging/tests/PublicEventOutboxTest.php` (in memory): a public event waits in the outbox until the
  channel runs, then leaves with its JSON payload and the `public.*` headers only; a public event published without
  the time of the fact is rejected.
- `packages/messaging/tests/Outbox/PublicEventOutboxIntegrationTest.php` (group `integration`, real PostgreSQL and
  RabbitMQ, Ecotone 1.328 without a licence key) proves that:
  - the event store append and the `enqueue` row commit together, and a command failing after the public event was
    stored leaves neither;
  - the forwarder publishes with the plain `DistributedBus` (free; only the *Service Map* variant is Enterprise), and a
    consumer in another deployment receives the JSON payload by its public name, with the `public.*` headers;
  - an event no deployment subscribes to leaves the outbox;
  - a repeated delivery with the same `public.eventId` is handled once (`#[Deduplicated]` on the consumer handler).
- `packages/messaging/tests/Recoverability/RetryPoliciesTest.php` (unit) checks the production retry templates: five
  growing delays then the dead letter, forwarding every 30 seconds for ever, and the forwarding error channel on the
  outbox and on every durable channel.
- `packages/messaging/tests/Recoverability/ErrorHandlingIntegrationTest.php` (group `integration`) proves that a
  failing handler on a DBAL channel is retried, then stored in the dead letter and replayed to its handler, and that a
  public event the outbox cannot forward (broker unreachable) stays in the outbox, is never dead-lettered and leaves
  once the broker is back. In Ecotone Lite, `run()` lets the error channel act only with `failAtError: false`, and a
  run with retries is bounded by `withExecutionAmountLimit()`: the time limit reads Ecotone's clock, which does not
  move in flow tests.

Notes:

- Event-store events need converters (hand-written, as in `packages/party/src/Infrastructure/Converter/`); consumers
  receive JSON payloads as arrays through `ArchIM\Infrastructure\Converter\JsonArrayConverter` in
  `packages/common`.
- The distributed consumer channel uses Enqueue's default receive timeout (10 s per empty poll), which is not
  configurable through `AmqpDistributedBusConfiguration`; integration tests are therefore slow (about a minute) and run
  in a separate CI job.
- Run them locally with `docker compose up -d postgres rabbitmq keycloak mailpit` and
  `bin/phpunit --group integration` (Keycloak and Mailpit serve the provider directory's tests, ADR 0023).
