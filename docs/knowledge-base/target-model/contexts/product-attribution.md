# Product attribution

Module combining two generic upstreams, Product and Party: which parties stand behind a product (manufacturer, brand
owner, importer) and since when. Neither Product nor Party knows about it; it keeps its own record of both from their
public events ([ADR 0021](../../../adr/0021-product-attribution-module.md), superseding
[ADR 0005](../../../adr/0005-product-references-parties.md)). Optional in a deployment
([ADR 0020](../../../adr/0020-deployments-composed-of-chosen-modules.md)).

## Main questions

- Which parties stand behind this product in a role (manufacturer, brand owner, importer), and since when?
- Which products does this party stand behind?
- Which parties stand behind the components of this assembly, down to the last level (the manufacturers of a pen's
  refill, spring, barrel and clip)?

## Model

### Whose fact it is

Ask what changes the fact and who is responsible for it:

- **A fact about the product**: it changes when the product changes, and it is part of the product's identity or
  compliance data: manufacturer (often together with the manufacturer's part number), brand owner, importer or the
  party responsible for the product on a market. → kept here as a `ProductPartyLink`: product, `PartyId`, a role from
  a configurable vocabulary, validity. Only the `PartyId` is stored; names and addresses are resolved by consumers from
  their own projection of Party.
- **A fact about the party**: it changes when the party's status changes (an authorisation is granted or lapses, a
  contract ends, a region is added): authorised service partner, certified installer, authorised reseller of a
  category. → kept in **Party** as a `Capability` with a `ProductScope` and a validity. "Who may service product X in
  region Y today" is a capability query in Party.
- A commercial agreement between a party and us about a product (purchase terms, a service contract for one
  customer's device) is neither: it belongs to a later module (purchasing, contracts).

### Links

`ProductPartyLink` is an event-sourced aggregate (stream `product_attribution_link`): a product (the module's own
`ProductId`, `{type, value}` as Product identifies a definition), a `PartyId` (the module's own identifier of a party,
`PublishedLanguage\PartyId`), a role and a validity (both ends inclusive). An invalidation only shortens it. A link
references the definition, not a version, and stays when the definition is withdrawn: who manufactured a product
remains a fact of its history.

- The role (`ProductPartyRole`: `manufacturer`, `brand-owner`, `importer`, …) is this module's vocabulary, a
  lower-case name with hyphens. It is **not** a role of the party in Party: a party that manufactures a product need
  not be described as a manufacturer anywhere else, so roles are never checked against Party.
- A link is created only when the configured `ProductPartyLinkDefiningPolicy` allows it, against a
  `ProductPartyLinkGraph` (in a deployment `DbalProductPartyLinkGraph`). `ProductPartyLinkPolicies::defaults()`: the
  product is published during the link (`ProductPublished`), the party is known (`PartyKnown`), the same party is not
  linked in the same role twice for overlapping periods (`NoDuplicateLink`). Customer rules: the role vocabulary
  (`RoleVocabulary`) and at most n parties in a role (`LimitOfPartiesInRole`, for example one brand owner).
- `NoDuplicateLink` and `LimitOfPartiesInRole` read the read model, so two concurrent additions of links (different
  streams) can both pass; the risk is accepted, as for cycles of Product's relationships.
- Links are not flagged for review: Party publishes no event for the removal of a party.

### What it knows of Product and Party

Every record is fed by public events received over the Distributed Bus, deduplicated by their public id, on a DBAL
channel of the module per upstream, and is idempotent and independent of the order of delivery. Moments are kept in
UTC. The tables are created by the module's migration, before the first command or event.

- **Known parties** (`KnownParties`, `product_attribution_known_parties`, channel `product_attribution.party_events`):
  `public.party.person_registered` and `public.party.organization_registered`; the party id, its kind, the version and
  the moment of registration. "Known" means registered in Party as far as this record says: a link to a party
  registered a moment ago may be rejected until the event arrives, and the caller retries.
- **Published products** (`KnownProducts`, `product_attribution_known_products`, channel
  `product_attribution.product_events`): the versions of product and package types published and their withdrawal.
  A product is published from the earliest `validFrom` of its versions until its withdrawal, exclusive, as in
  Product's own `BothProductsDefined`; a draft is not enough. `ProductPublished` asks whether that period overlaps the
  link's validity.
- **Compositions** (`Compositions`, `product_attribution_compositions`, the same channel): Product's relationships of
  type `CONSISTS_OF` only, with their validity; others are ignored. A relationship known only by its invalidation is
  kept but not followed until its addition arrives. The parties of an assembly's components follow these edges
  recursively, at a moment, bounded (`MAX_DEPTH`) and guarded against cycles, as Product's own traversal is; it never
  reads Product's tables.

A record starts with the events published after the module's queues were bound: in an installation where Product and
Party already hold data, they re-publish their history to it as a post-deploy step
([ADR 0010](../../../adr/0010-initial-state-of-a-new-consumer-of-public-events.md)), otherwise links to earlier
products and parties are rejected for good. The module's own history (`ProductAttributionHistory`, every public event,
`RepublishablePublicEvents`) is re-published to a consumer deployed later, Catalog first of all.

### Queries

`ReadModel\ProductAttributionQueriesGateway`, on `ProductPartyLinksProjection` (synchronous, in the command's
transaction) and the compositions, valid at a moment: the parties of a product (by role), the products of a party (by
role), and the parties behind every component of an assembly down to the last level. The queries of a party's products
may return a withdrawn product; the parties of components follow composition edges, which end with the withdrawal.

## Published language

- Gateways: `ProductPartyLinkGateway` (`add`, `invalidate`); `ReadModel\ProductAttributionQueriesGateway`
  (`partiesOf`, `productsOf`, `partiesOfComponents`).
- Public events: `public.product_attribution.product_party_link_added` and
  `public.product_attribution.product_party_link_invalidated` (the product as `{type, value}`, the party as its id, the
  role from the module's vocabulary), with JSON schemas and examples in
  `packages/product-attribution-contract/schema/public-event/` (shared definitions in
  `product_attribution.definitions.json`).
- HTTP API (target): `/product-attribution/v1/links`, `/product-attribution/v1/products/{id}/parties`,
  `/product-attribution/v1/products/{id}/components/parties`, `/product-attribution/v1/parties/{id}/products`.

## Dependencies

- Product (Customer-Supplier, asynchronous, ACL): published and withdrawn definitions and `CONSISTS_OF` relationships,
  from its public events. Only Product's event schemas are shared: the module's consumer-side contract test reads their
  examples, and its suite runs in CI when they change.
- Party (Customer-Supplier, asynchronous, ACL): registrations of persons and organizations, from its public events,
  checked the same way against Party's schemas.
- Consumers: Catalog (the parties behind a product on offers, completeness by role), later Syndication.

## Status

| Assumption | Status |
|---|---|
| Links moved out of Product unchanged: aggregate, role vocabulary, default and customer policies, queries | ✅ phase 7 |
| Own records of Product's published and withdrawn definitions and compositions, and of Party's registrations | ✅ phase 7: `KnownProducts`, `Compositions`, `KnownParties`, consumer-side contract tests on Product's and Party's schemas |
| Public events with JSON schemas and contract tests | ✅ phase 7, consumer side with a stand-in Catalog |
| History re-published to a consumer deployed later; Product's and Party's history re-published to it | ✅ phase 7: `ProductAttributionHistory`, `RepublishablePublicEvents` |
| Architecture tests (published language, subscriptions by name, foreign events over the Distributed Bus) | ✅ `phparkitect.php`, `PublishedLanguageBoundaryTest`, `ArchitectureTest` |
| HTTP API, deployment unit | ⬜ [phase 9](../roadmap.md#phase-9--runtime-and-access) |

## Open points

- Flagging links for review when a party is removed waits for Party to publish the removal of a party; the removal
  may arrive before the registration and then needs a tombstone with its version.
- "Which of our products contain parts from manufacturer X" (products of a party, then where-used up to the top) is not
  a query yet; it would follow the compositions upwards.
- Role vocabulary per customer (manufacturer, brand owner, importer, responsible person): configured with
  `RoleVocabulary`; without it any well-formed role is accepted.
