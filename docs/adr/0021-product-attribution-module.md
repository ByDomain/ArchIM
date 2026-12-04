# 0021. Product attribution: product–party links as a module of their own

- Status: Accepted
- Date: 2026-12-04

## Context

[ADR 0005](./0005-product-references-parties.md) placed the links between a product and the parties behind it
(manufacturer, brand owner, importer) in Product. Product keeps a projection of Party's public events
(`product_known_parties`) and checks a link against it. Product is therefore the only generic module with an upstream:
it requires `archim/party-contract`, consumes Party's events and has to switch its policy off where Party does not run.

[ADR 0020](./0020-deployments-composed-of-chosen-modules.md) makes Party and Product the default modules of every
deployment and tests a module with no upstream in isolation. The module conventions keep generic modules free of
concepts that need two modules: anything combining them goes into a module of its own.

## Options

1. **Keep the links in Product** (ADR 0005): no move, but Product stays coupled to Party, and a deployment without
   Party needs configuration to switch the policy off.
2. **A module of its own over Product and Party**: Product and Party have no upstream; the links live in a module that
   consumes the public events of both and is deployed only where it is wanted.

## Decision

Option 2. The new module is **Product attribution** (`archim/product-attribution`, namespace
`ArchIM\ProductAttribution`, with `archim/product-attribution-contract` and `archim/product-attribution-app`). It is
optional ([ADR 0020](./0020-deployments-composed-of-chosen-modules.md)): it combines two default modules.

- **What moves out of Product**: the `ProductPartyLink` aggregate and its stream, the role vocabulary
  (`ProductPartyRole`), the defining policies (`ProductPublished`, `PartyKnown`, `NoDuplicateLink`, `RoleVocabulary`,
  `LimitOfPartiesInRole`) and the graph they read, the commands and gateway of links, the module's own `PartyId`, the
  record of known parties fed by Party's events, and the queries of links (the parties of a product, the products of a
  party, the parties of an assembly's components). The model itself does not change. No data moves: no module is
  deployed, so the `product_party_link` stream exists only in tests.
- **What it needs from Product**: its own projection of Product's public events: the versions of product and package
  types published and their withdrawal (`public.product.product_type_version_published`,
  `public.product.product_type_withdrawn`, `public.product.package_type_version_published`,
  `public.product.package_type_withdrawn`), for `ProductPublished`, and the relationships
  (`public.product.product_relationship_added`, `…_invalidated`, with type, quantity and validity), for the parties of
  an assembly's components. The traversal of `CONSISTS_OF` relationships, recursive and bounded as in Product
  (`MAX_DEPTH`), is reimplemented on that projection. It never reads Product's tables.
- **What it needs from Party**: the record of known parties, as Product keeps it today (ADR 0005's option 2 carries
  over unchanged).
- **Public events**: the module publishes `public.product_attribution.product_party_link_added` and
  `public.product_attribution.product_party_link_invalidated`, with their schemas in its contract package. Product stops
  publishing `public.product.product_party_link_*`, and `archim/product-contract` drops their schemas. The rule of
  [public events](../knowledge-base/engineering/public-events.md#versioning) keeps an old name until every consumer has
  moved: the only consumer of these events, Catalog, is in this repository and moves in the same change, and no module
  is deployed, so the condition is met at once and the old names are not published next to the new ones. `v0.1.0` of the
  packages still carries the old events; the next minor release (`0.2.0`) removes them, as a 0.x release may, and its
  release notes say so.
- **Consumers**: Catalog consumes the new events instead of Product's, and its contract tests require
  `archim/product-attribution-contract`.
- **Product** loses its dependency on Party: `archim/party-contract`, the `product.party_events` channel and the
  record of known parties go. Party does not change: its `ProductScope` holds product identifiers as plain strings.
- **Re-publication** ([ADR 0010](./0010-initial-state-of-a-new-consumer-of-public-events.md)): Product's
  re-publishable history loses the link events; the new module re-publishes its own history, and a deployment that
  enables it later has Product and Party re-publish theirs to it.

## Consequences

- Product and Party are both tested in isolation; Product attribution is tested in its own context and against the
  contracts of Product and Party.
- A deployment of Party and Product alone carries no link code, no projection of the other module and no configuration
  to switch a policy off.
- A link is checked against two eventually consistent projections instead of one: a link to a product published or a
  party registered a moment ago may be rejected until the event arrives, and is retried.
- The move is a breaking change of `archim/product-contract` and of Product's published language within 0.x.
- Supersedes ADR 0005; its decision (projections, no synchronous call) holds for the new module.

## Next evolution step

Flagging links for review when Party publishes the removal of a party, as ADR 0005 planned, now in Product
attribution.
