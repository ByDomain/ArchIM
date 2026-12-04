# 0005. Product references parties

- Status: Superseded by [0021](./0021-product-attribution-module.md)
- Date: 2026-11-24

## Context

Products are linked to parties: a manufacturer, a brand owner, an importer, an authorised service partner. Until now
Product and Party were both generic upstreams with no outgoing dependency on another ArchIM module
([07](../knowledge-base/modeling/07-dependency-direction-and-core.md)); giving one of them a dependency must be an
explicit decision.

The links split by ownership ([Product card](../knowledge-base/target-model/contexts/product.md#productparty-links)):

- facts about the product (manufacturer, brand owner, importer) are `ProductPartyLink`s in Product, holding a `PartyId`;
- facts about the party (authorised service partner, certified installer, reseller of a category) are Party
  `Capability`s with a `ProductScope` — Party holds product identifiers, Product knows nothing about them.

The open question is whether Product checks that a linked party exists and plays a suitable role.

## Options

1. **Store the `PartyId` without verification.** Product has no dependency; an unknown or unsuitable party is detected
   only by consumers.
2. **Product keeps a projection of Party's public events** (party id, kind, roles, removed or not) and a
   `ProductPartyLinkDefiningPolicy` checks it when a link is created. Product depends on Party's published language
   only, asynchronously; it keeps working when Party is down, with eventually consistent checks.
3. **Synchronous call to Party's API when a link is created.** Always fresh, but temporal coupling between two
   deployments inside a write — against target-model principles 1 and 4.

## Decision

Option 2. A party that is removed later does not invalidate existing links automatically; Product reacts to
`public.party.*` events by flagging links for review (a link to a removed party is a data-quality issue, not an
invariant). Flagging waits until Party publishes the removal of a party; see [Implementation](#implementation).

Party is the base module of every installation that uses product–party links. If an installation runs Product without Party, option 1 is the fallback, with the policy switched off
by configuration.

## Consequences

- Product's product–party links come after Party publishes public events ([roadmap](../knowledge-base/target-model/roadmap.md), phase 1).
- Product depends on Party's published language only, asynchronously; Party never depends on Product.
- Links are checked against an eventually consistent projection: a link created right after a party was registered
  may be rejected until the event arrives, and is retried.
- The same link applies to every product type, including components of an assembly: the manufacturer of each
  component (for example the refill, spring and barrel of a pen) is a product–party link of that component.

## Implementation

Phase 2c, 2026-11-27 ([Product card](../knowledge-base/target-model/contexts/product.md#productparty-links)):

- Product holds its own `PartyId` (`Product\PublishedLanguage\PartyId`), never Party's classes; across deployments
  only Party's event schemas are shared.
- Product's record of known parties (`product_known_parties`) is fed by `public.party.person_registered` and
  `public.party.organization_registered` only: the party id, its kind, the version and the moment of registration. The
  events arrive over the Distributed Bus, are deduplicated by their public id and handled on Product's own
  `product.party_events` DBAL channel. Product's consumer-side contract test reads Party's schema examples.
- `ProductPartyLinkPolicies::defaults()` checks that the product is published during the link, that the party is
  known and that the link is not a duplicate. It does **not** check the party's roles: the role of a link
  (manufacturer, brand owner, importer, …) is Product's own vocabulary, and a party that manufactures a product need
  not be described as a manufacturer in Party. A customer restricts the vocabulary (`RoleVocabulary`) or the number of
  parties in a role (`LimitOfPartiesInRole`).
- Flagging links for review is not implemented: Party publishes no event for the removal of a party. It is added when
  Party does; erasure of personal data (`public.party.personal_data_erased`) is not a removal. A removal may arrive
  before the registration, so it will need a record of its own with its version (a tombstone).
- **Initial state.** The outbox drops an event no queue is bound to ([outbox](../knowledge-base/engineering/outbox.md)),
  so Product knows only the parties registered after its queue was bound to Party's events. Deployment order: Product's
  consumer and its queue binding before Party's first publication. For an installation where Party already holds
  parties, Party re-publishes its registrations to Product as a post-deploy step
  ([ADR 0010](./0010-initial-state-of-a-new-consumer-of-public-events.md)): `public.party.person_registered` and
  `public.party.organization_registered` for the consumer `product`. Without it every link to an earlier party is
  rejected for good, not only until its event arrives.
