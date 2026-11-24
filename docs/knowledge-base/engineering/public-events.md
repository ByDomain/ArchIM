# Public events

Modules integrate asynchronously only through the owner's public events, delivered over AMQP. Event-sourcing events
and other internal events stay private to the package that records them (target model,
[principle 3](../target-model/README.md#principles)).

## Naming and shape

- A public event has a public name in the format `public.<module>.<fact_in_past>`, for example
  `public.party.person_registered`, `public.product.product_type_version_published`,
  `public.catalog.catalog_entry_withdrawn`. The name is the routing key and the only name consumers know.
- The class lives in the owner's `PublishedLanguage/PublicEvent/`, implements `ByDomain\ArchIM\Messaging\PublicEvent`
  and exposes `publicName()`. It is never stored in the event store and never applied by an `#[EventSourcingHandler]`;
  no `#[NamedEvent]` name may start with `public.`.
- Private (event-sourcing) events live in the module's `Event/` namespace (for Party `ByDomain\ArchIM\Party\Event`),
  never in `PublishedLanguage/`. Their `#[NamedEvent]` names are what the event store relies on.
- The payload carries the owner's aggregate identifier and version (`id`, `version`; `FactOfAggregate` implements
  `factId()` and `factVersion()` from them) plus the business fields the consumers need to react without calling
  back. Prefer one stable event with a computed value over many granular ones (see [Events](../modeling/04-events.md)).
  One private event gives at most one public event of a name: `public.eventId` is derived from the name, `id` and
  `version`.
- Public properties hold only scalars, arrays of them, `\DateTimeImmutable` (published as ISO 8601 with
  microseconds) and backed enums; `PublicEventPayload` rejects anything else. Open validity bounds are published as
  `null`, never as the 1970 or year-292277026596 sentinels of `Validity`.
- The owner keeps a JSON Schema (2020-12) with `examples` for every public event in its package
  (`PublishedLanguage/PublicEvent/schema/<public name>.json`) and for every command or reply it accepts or sends over
  the Distributed Bus (`PublishedLanguage/schema/`). Its contract test checks both sides with
  `ByDomain\ArchIM\Messaging\Contract\JsonSchemaContract` (`packages/messaging/tests`): the messages it sends match,
  the examples are accepted, every public event has a schema. Ordering has them; Party gets them in phase 1.

## Publishing

1. An aggregate records a private event.
2. A translator in the owner's `Infrastructure/PublicEvent/` handles the private event by its `#[NamedEvent]` name,
   inside the command transaction. It reads the aggregate id, version and time from
   `SourceEvent::fromMetadata($metadata)` and publishes the public event with `EventBus::publish()` and
   `$source->publicMetadata()`:

   ```php
   #[EventHandler(listenTo: Event\RoleAdded::NAME, endpointId: 'party.public_event.role_added')]
   public function roleAdded(Event\RoleAdded $event, array $metadata, #[Reference] EventBus $eventBus): void
   {
       $source = SourceEvent::fromMetadata($metadata);
       $eventBus->publish(
           new PublicEvent\RoleAdded($source->aggregateId, $source->version, (string) $event->role, $event->addedAt),
           metadata: $source->publicMetadata(),
       );
   }
   ```

3. `ByDomain\ArchIM\Messaging\Outbox\PublicEventOutbox` stores it in the module's [outbox](./outbox.md) and later
   sends it with `DistributedBus::publishEvent()` using the public name as the routing key and these headers (and
   no others):
   - `public.eventId` — a UUIDv5 of the public name, `id` and `version` (`PublicEventId`), stable across retries and
     re-publication;
   - `public.owner` (the second segment of the public name) and `public.name`;
   - `public.occurredAt` — unix seconds of the source event (not the time of publication). A public event published
     without it is rejected.

## Consuming

- A consumer in another module does not depend on the owner's package. It subscribes by name and maps the payload
  into its own class in an ACL:

  ```php
  #[Distributed]
  #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'catalog.manufacturer_registered')]
  #[Asynchronous('catalog.inbox')]
  #[EventHandler(listenTo: 'public.party.organization_registered', endpointId: 'catalog.manufacturer_registered')]
  public function whenOrganizationRegistered(array $payload, array $metadata): void
  ```

- Use the consumer's own asynchronous channel, so a failing consumer does not block others.
- `#[Deduplicated]` drops a repeated delivery within the deduplication window (seven days by default). Consumers must
  also be naturally idempotent on `(id, version)`, for example by applying a change only when `version` is greater
  than the stored one; this also tolerates out-of-order delivery.
- Use `public.occurredAt` as the time of the fact, not the framework timestamp.

## Versioning

- A public event is a contract. Adding an optional field is compatible; renaming or removing a field, or changing its
  meaning, requires a new event name (`…_v2`) published next to the old one until every consumer has moved.
- Because modules are deployed independently, the owner publishes both versions for at least one release of every
  consumer.

## Architecture safeguard

Party has `packages/party/tests/PublishedLanguageBoundaryTest.php`; every module that publishes copies it. It fails
when the published language references private events or infrastructure, a stored event lives outside `Event/` or has
a `public.` name, a public event is stored, badly named or not unique, or an aggregate applies a public event.

To do (phase 1, with the second publishing module): an architecture test per package that fails when:

- an `#[EventHandler]` subscribes to another package's class or `#[NamedEvent]` name instead of a `public.` name;
- a class from another package's namespace is imported, except `ByDomain\ArchIM\*` types from `packages/common`;
- a public event has a `#[NamedEvent]`, is applied by an `#[EventSourcingHandler]`, or its name is not
  `public.<module>.<fact_in_past>`.
