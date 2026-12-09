# Public events

Modules integrate asynchronously only through the owner's public events, delivered over AMQP. Event-sourcing events
and other internal events stay private to the package that records them (target model,
[principle 3](../target-model/README.md#principles)).

## Naming and shape

- A public event has a public name in the format `public.<module>.<fact_in_past>`, for example
  `public.party.person_registered`, `public.product.product_type_version_published`,
  `public.catalog.catalog_entry_withdrawn`. The name is the routing key and the only name consumers know.
- The class lives in the owner's `PublishedLanguage/PublicEvent/`, implements `ArchIM\Messaging\PublicEvent`
  and exposes `publicName()`. It is never stored in the event store and never applied by an `#[EventSourcingHandler]`;
  no `#[NamedEvent]` name may start with `public.`.
- Private (event-sourcing) events live in the module's `Event/` namespace (for Party `ArchIM\Party\Event`),
  never in `PublishedLanguage/`. Their `#[NamedEvent]` names are what the event store relies on.
- The payload carries the owner's aggregate identifier and version (`id`, `version`; `FactOfAggregate` implements
  `factId()` and `factVersion()` from them) plus the business fields the consumers need to react without calling
  back. Prefer one stable event with a computed value over many granular ones (see [Events](../modeling/04-events.md)).
  One private event gives at most one public event of a name: `public.eventId` is derived from the name, `id` and
  `version`.
- A private event and its public event are separate classes even when they carry the same value. Product is a
  deliberate exception in shape, not in classes: a published definition version is stored and published in one shape
  (`DefinitionShape`, event-carried state), so changing that shape needs both a new public event version and an
  upcaster ([ADR 0009](../../adr/0009-event-sourced-product-definitions-with-immutable-versions.md)).
- Public properties hold only scalars, arrays of them, `\DateTimeImmutable` (published as ISO 8601 with
  microseconds) and backed enums; `PublicEventPayload` rejects anything else. Open validity bounds are published as
  `null`, never as the 1970 or year-292277026596 sentinels of `Validity`.
- The owner keeps a JSON Schema (2020-12) with `examples` for every public event in its contract package
  (`packages/<module>-contract/schema/public-event/<public name>.json`,
  [ADR 0013](../../adr/0013-message-contracts-in-packages-of-their-own.md)) and for every command or reply it accepts
  or sends over the Distributed Bus (`schema/distributed/`); tests find them through `<Module>Contract`. Its
  contract test checks both sides with
  `ArchIM\Testing\JsonSchemaContract` (`archim/testing`): the messages it sends match,
  the examples are accepted, every public event has a schema. Definitions shared by several schemas of a module live
  next to them (`party.definitions.json`, `product.definitions.json`, `issue.json`) and are referenced by a relative
  `$ref`. Ordering, Party, Product, Product attribution and Access have them; the contract tests of Party, Product,
  Product attribution and Access also run a stand-in consumer in another deployment on every example and on what the
  module publishes, and an integration test checks the JSON the outbox actually forwards.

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

3. `ArchIM\Messaging\Outbox\PublicEventOutbox` stores it in the module's [outbox](./outbox.md) and later
   sends it with `DistributedBus::publishEvent()` using the public name as the routing key and these headers (and
   no others):
   - `public.eventId` — a UUIDv5 of the public name, `id` and `version` (`PublicEventId`), stable across retries and
     re-publication;
   - `public.owner` (the second segment of the public name) and `public.name`;
   - `public.occurredAt` — unix seconds of the source event (not the time of publication). A public event published
     without it is rejected.

The translator also serves re-publication (below), which calls its handlers directly with stored events. Every handler
therefore takes the private event first (it is matched by its class), then the metadata and the `EventBus`, and does
nothing but publish public events.

## Consuming

- A consumer in another module does not depend on the owner's package, only on its contract package, in
  `require-dev`, for its consumer-side contract tests. It subscribes by name and maps the payload into its own class
  in an ACL:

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

## Re-publication to a new consumer

An event no queue is bound for is dropped, so a consumer deployed later has the owner's history re-published to it
([ADR 0010](../../adr/0010-initial-state-of-a-new-consumer-of-public-events.md)), as a post-deploy step:

- The owner lists the public events it may re-publish in `PublishedLanguage\RepublishablePublicEvents` (facts that
  build state; not events that start work elsewhere; `ContractTest` keeps it in step with the schemas) and its
  history in `Infrastructure\PublicEvent\<Module>History`: its streams in order and its translator. Ordering
  re-publishes nothing.
- `Messaging\Republication\RepublicationGateway::republish(new RepublishPublicEvents('<consumer service>', [...]))`
  reads the streams page by page, translates every stored event with the live translator and stores each requested
  public event in the outbox channel `archim.republication`, with the headers of its live publication. The forwarder
  (`ecotone:run archim.republication`) sends each one to the consumer's deployment only
  (`DistributedBus::sendCommand`); other subscribers receive nothing.
- Every consumer deployment loads `Messaging\Republication\RepublishedPublicEventReceiver`, which publishes a
  re-published event on its own bus under its public name, so it reaches the handlers above, with their deduplication
  and their channels. A re-published event has the `public.eventId` of the original publication.
- Run it once the consumer's deployment is running: the owner first sends it a probe and fails at once
  (`ConsumerNotDeployed`), storing nothing, when no deployment of that service name has declared its queue. Without
  the probe every event of the history would be retried for ever.
- Streams are read one after another, so events arrive in another order than they were published; consumers compare
  versions anyway. Erased personal data is re-published erased; a person erased while their events wait in
  `archim.republication` has them sent as stored, followed by `personal_data_erased`, the same window as the live
  outbox.
- The translator's handlers are matched by the class of the private event: one handler per class, typed with the
  concrete class, taking exactly the event, its metadata and the `EventBus` (`HistoryTranslation` refuses anything
  else).
- A kernel provides the histories of the owners it runs as `RepublishableHistories` (one per owner, usually one; [ADR
  0024](../../adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)). A public name belongs to one owner,
  so a request is served from the history of the owner of each requested event, in the order of the histories, and
  the histories of other owners are not read.
- The consumer is addressed by the service name of its kernel. In a kernel running several consumers of the owner,
  all of them receive the re-published events; those that already have them drop them by `public.eventId` and
  version, as they do for live events.

## Versioning

- A public event is a contract. Adding an optional field is compatible; renaming or removing a field, or changing its
  meaning, requires a new event name (`…_v2`) published next to the old one until every consumer has moved.
- Because modules are deployed independently, the owner publishes both versions for at least one release of every
  consumer.
- In a 0.x release, an event whose every consumer lives in this repository and which no deployment publishes yet may
  be renamed or moved without the old name: its consumers move in the same change, and the next minor release drops
  the old name and says so in its release notes ([ADR 0021](../../adr/0021-product-attribution-module.md)). On the
  same terms a field may change its type in place, its consumers moving in the same change and the release notes
  saying so; the owner keeps reading its own stored events of the old shape (the applicability numbers of Product's
  definitions, integers in 0.1, decimal strings from the next minor release).

## Architecture safeguard

`phparkitect.php` (whole repository, `composer phparkitect`, run in CI) fails when:

- a module's library code or runtime package uses another module at all, or a module's tests use another module
  outside its published language; Messaging uses a module; the shared kernel uses a module or Messaging (tests
  included);
- a module's published language or read side uses its private events or infrastructure;
- a class in an `Event` namespace has no `#[NamedEvent]`, a named event lives outside an `Event` namespace or
  implements `PublicEvent`, or a class in `PublishedLanguage\PublicEvent` does not implement `PublicEvent` or is named;
- a gateway (`*Gateway` interface of the published language or read side) has no `#[DbalTransaction]`; the
  reflection test below checks every `#[BusinessMethod]` interface, however it is named.

What a namespace rule cannot see stays in two reflection tests per publishing module (Party, Product and Product
attribution have both, Ordering the first one; a new publishing module copies them):

- `PublishedLanguageBoundaryTest` (the module's own code) fails when a stored event has a `public.` name, a public
  event is badly named (not `public.<module>.<fact_in_past>`) or not unique, an aggregate applies a public event, or
  an interface with a `#[BusinessMethod]` has no `#[DbalTransaction]`.
- `ArchitectureTest` (every other package's `src/` and `tests/`, the module's runtime package exempt) fails when an
  `#[EventHandler]` subscribes by a string to one of the module's private event names.

Subscribing by class or by a constant to another module's private event needs an import of it, which `phparkitect.php`
rejects. Still to do: one shared reflection test instead of a copy per module.
