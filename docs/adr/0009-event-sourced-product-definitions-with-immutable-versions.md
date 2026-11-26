# 0009. Event-sourced product definitions with immutable versions

- Status: Accepted
- Date: 2026-11-26

## Context

Product is the "office of definitions" ([Product](../knowledge-base/target-model/contexts/product.md)). Until phase 2
its product types were read from JSON files (`JsonFileProductTypeRepository`, read-only), with no versions. Catalog,
Syndication and later Pricing need to know which definition was valid on a given day and what replaced what, and a
definition must not change under an offer that already references it. A definition is edited many times before it is
released, and someone reviewing it wants to see what changed.

## Options

1. **Event-sourced definition**: one aggregate per product identifier, with its drafts and publications as events.
   The history of drafts is kept, and each published version is stored as a whole in its event.
2. **State-stored definition with a table of immutable versions**: the draft is a row updated in place, and publishing
   copies it to a version table. Simpler to write, but the history of drafts is lost, and it departs from Party and
   Ordering, which are event-sourced with hand-written converters.

## Decision

Option 1.

- `ProductDefinition` is an event-sourced aggregate (stream `product_definition`), identified by the string of its
  `ProductIdentifier`. Its kind (product type or package type) is fixed by its first draft.
- Lifecycle: `DefineDraft` (creates the definition, or replaces the draft; at most one draft) → `PublishVersion`
  (the draft becomes version `n + 1`, valid from a business date) → … → `WithdrawDefinition` (final). `DiscardDraft`
  drops a draft.
- Version `n` is valid from its `validFrom` until the `validFrom` of version `n + 1` or the withdrawal (exclusive).
  A new version and a withdrawal must start after the latest version's `validFrom`, so a published version is never
  changed, not even its validity in the past.
- The definition is stored and published in one lossless shape (`DefinitionShape`, `product.definitions.json`):
  features with their constraints, applicability and selection rules in the configuration their factories read.
  `VersionPublished` carries the whole definition, so the public events
  `public.product.{product,package}_type_version_published` carry it to consumers (event-carried state).
- "Valid at a date" and the list of definitions are answered by a synchronous projection
  (`DefinitionVersionsProjection`, `ProductQueriesGateway`); the draft by the aggregate (`ProductDefinitionGateway::draftOf`).
- `JsonFileProductTypeRepository` and `ProductTypeRepository` are removed. `ConfigurableProductTypeFactory` stays as
  an import format.

## Consequences

- The history of drafts and publications is in the stream; a published version can be read as it was.
- Changing the shape of a definition changes the published language and the stored events together: it needs a new
  public event version and an upcaster. Sharing one shape is a deliberate exception to keeping the stored shape
  independent of the public contract ([public events](../knowledge-base/engineering/public-events.md)): the private and
  public events stay separate classes, but a published version is the same definition in both.
- A version's end is exclusive, unlike `Validity` and Party's read models, which include their ends
  ([timestamps](../knowledge-base/engineering/timestamps.md)).
- A definition's stream grows with every draft. Drafts are rare compared with reads, and reads go to the projection.
- Validity is not editable: a version published with a wrong date is corrected by publishing the next version, or by
  withdrawing the definition.

## Next evolution step

- Review before publication (a `ReadyForReview` state and the reviewer) when a customer needs it.
- Snapshots of the aggregate if a definition collects many drafts.
