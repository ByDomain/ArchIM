# Product

Generic upstream module: the "office of definitions". It answers what can be offered, what it consists of, how
products relate to each other and which parties stand behind a product — and knows nothing about campaigns,
channels or customers. The base of the PIM side. Archetype: [Product](../../archetypes/product.md).

## Main questions

- Which product types and packages exist, and which features may vary within which constraints?
- Are these feature values valid for this product type? Is this selection valid for this package?
- Which version of a definition was valid on day X, and what replaced what?
- When does a definition apply (applicability constraints)?
- What does this product consist of (components, sub-assemblies, quantities), and where is this component used?
- Which products complement, replace, substitute or are compatible with this one?
- Which parties stand behind this product (manufacturer, brand owner, importer), since when?

## Model

### Definitions

- `ProductType` (leaf) and `PackageType` (composite) implement `Product`. Features are types with constraints; values
  are validated in the model. Applicability is a composable constraint evaluated against an `ApplicabilityContext`.
- A definition (`ProductDefinition`, event-sourced, stream `product_definition`) has a stable identity and immutable
  **versions** ([ADR 0009](../../../adr/0009-event-sourced-product-definitions-with-immutable-versions.md)). A draft is
  defined and redefined (`DefineDraft`, at most one draft), then **published** (`PublishVersion`) as version `n + 1`
  valid from a business date; a published version is never changed, a change is a new version. Version `n` is valid
  until the next version's `validFrom` or the withdrawal (`WithdrawDefinition`, final), exclusive. The definition is
  the consistency unit only for "one draft at a time" and "versions follow each other in time". Its kind (product or
  package type) is fixed by its first draft. Review before publication is not modelled yet.
- A definition is stored and published in one lossless shape (`Infrastructure/Converter/DefinitionShape`,
  `product.definitions.json`): features with their constraints, applicability and selection rules in the configuration
  their factories read, metadata as a list of key and value pairs.
- Instances (serial numbers, batches) are not kept here; the tracking strategy only says how they would be
  identified.

### Four kinds of links — do not mix them

| Kind | Question | Example | Where | Consistency |
|---|---|---|---|---|
| **Package** | what may the customer choose to get together? | laptop + one of two bags + optional antivirus | `PackageType` with `ProductSet`s and `SelectionRule`s (exists) | part of the package definition version |
| **Composition** (structure) | what does this product physically or technically consist of? | a pen consists of a refill, a spring and a barrel; the barrel may itself be a sub-assembly | `ProductRelationship` of a structural type, with quantity and unit | eventual; cycle check by policy |
| **Commercial relationship** | how do products relate in the offer? | model 2024 replaces model 2023; adapter compatible with a stroller | `ProductRelationship` of a commercial type | eventual (soft hints, not invariants) |
| **Product–party link** | which party stands behind the product? | manufacturer, brand owner, importer, authorised service partner | depends on whose fact it is — see below | eventual |

A package is a choice; a composition is a fact about the product. A package can contain products that themselves
have a composition, and a component can be sold on its own (a spare part) — it is still one product type, linked twice.
Product variants (colour, capacity) are neither: they are feature values of one type, or separate types when they
differ in business, cost or operations (see [the archetype](../../archetypes/product.md)).

### Example: a pen and its components

A pen is not a package — nobody chooses its spring — but production needs a refill, a spring and a barrel, and the
business wants to know who makes each of them.

```
ProductType "Pen P-100"
  ├─ CONSISTS_OF 1 × ProductType "Refill R-7"      ── manufacturer: Party "Ink Works"
  ├─ CONSISTS_OF 1 × ProductType "Spring S-2"      ── manufacturer: Party "Spring Co"
  └─ CONSISTS_OF 1 × ProductType "Barrel B-100"    ── manufacturer: Party "Plast Ltd"
                        └─ CONSISTS_OF 1 × ProductType "Clip C-1" ── manufacturer: Party "Metal Parts"
ProductType "Refill R-7" ── SPARE_PART_FOR ──▶ "Pen P-100"
```

- Every component is a `ProductType` in its own right, defined in Product like any other product. A component does
  not have to be offered: whether it appears in a catalog (for example the refill as a spare part) is Catalog's
  decision, not Product's.
- The manufacturer of each component is a product–party link of that component, not of the pen
  ([ADR 0005](../../../adr/0005-product-references-parties.md)). The pen may have its own manufacturer link as well.
- Questions this answers through the relationship read model: "what is the pen made of, down to the last level",
  "which products use spring S-2", "which manufacturers supply components of the pen", "which of our products contain
  parts from manufacturer X". The last two combine both graphs: composition edges in Product and product–party links
  to Party.

### Product relationships

- `ProductRelationship` is a separate entity with its own identifier, `from`, `to`, a type and a validity. A
  `ProductType` does not hold its relationships: with thousands of products and tens of thousands of edges, keeping
  them inside the definition would make every change lock and load the whole neighbourhood
  ([graphs](../../archetypes/graphs.md)).
- Types are a **closed vocabulary** owned by Product (unlike Party, whose relationship names are open):
  - commercial (from the Product archetype): `UPGRADABLE_TO`, `SUBSTITUTED_BY`, `REPLACED_BY`, `COMPLEMENTED_BY`,
    `COMPATIBLE_WITH`, `INCOMPATIBLE_WITH`;
  - structural (ArchIM): `CONSISTS_OF` (assembly → component, with quantity and unit; multi-level through
    sub-assemblies), `SPARE_PART_FOR`, `ACCESSORY_FOR`.
- `ProductRelationship` is an event-sourced aggregate (stream `product_relationship`), `ProductRelationshipType` the
  vocabulary. `CONSISTS_OF` carries the quantity of the component in one assembly (a positive `Quantity`); no other
  type has a quantity.
- Relationships are directed; a symmetric one (`COMPATIBLE_WITH`, `INCOMPATIBLE_WITH`) is one relationship that the
  read model stores in both directions (a `reverse` row), so that the symmetry is visible in the data and a product
  sees it from its side; its public event says `symmetric: true`.
- A relationship is created only when the configured `ProductRelationshipDefiningPolicy` allows it, against a
  `ProductGraph` (in a deployment `DbalProductGraph`, over the read models in the command's transaction).
  `ProductRelationshipPolicies::defaults()` composes the rules every customer needs: no relationship of a product with
  itself (`NoSelfRelationship`); both products published for some time within the relationship's validity
  (`BothProductsDefined`: a definition's published period runs from its first version's `validFrom` until the
  withdrawal, exclusive, so a draft is not enough, a relationship wholly before the first version or after the
  withdrawal is rejected, and a definition withdrawn from a future date still takes relationships starting before); no relationship
  defined twice for overlapping periods, from either side when symmetric (`NoDuplicate`); no cycle in `CONSISTS_OF`,
  `UPGRADABLE_TO` or `REPLACED_BY` among relationships overlapping in time (`NoCycle`). Customer rules are added next
  to them, for example `LimitOfRelationships` (complements per product); a substitute within the same category is
  such a rule, not written yet. The deployment configures the service.
- Relationships reference definitions, not versions, and carry their own validity (both ends inclusive, like
  `Validity`). An invalidation only shortens it. When a definition is withdrawn, `RelationshipsOfWithdrawnDefinitions`
  ends its relationships just before `withdrawnFrom`, asynchronously on Product's internal `product.housekeeping` DBAL
  channel: the withdrawal enqueues the event in its transaction, its handler enqueues one
  `InvalidateProductRelationship` per relationship, and each is handled in a transaction of its own (a failure ends
  the others and is retried). A short window of stale relationships is acceptable because they are
  information and recommendations, not transactional rules. A relationship that starts on or after the withdrawal
  cannot be shortened and stays. Two concurrent additions can still close a cycle; the risk is accepted (a periodic
  check is not written yet), unless a customer needs structures for manufacturing, in which case the assembly root
  becomes the consistency unit.
- Queries (`ProductQueriesGateway`, on the read model `ProductRelationshipsProjection`, valid at a moment): components
  of an assembly, one level or exploded depth first with the quantities along the path multiplied (`totalQuantity`, in
  the component's unit), where-used of a component, directly or up to the top assemblies, and related products by
  type. The tables the policies read are created by the module's migration, before the first relationship.

### Product–party links

Ask whose fact it is — what changes it and who is responsible for it:

- **A fact about the product** — it changes when the product changes, and it is part of the product's identity or
  compliance data: manufacturer (often together with the manufacturer's part number), brand owner, importer or the
  party responsible for the product on a market. → kept in **Product** as `ProductPartyLink`: product definition,
  `PartyId`, a role from a configurable vocabulary, validity. Product stores only the `PartyId`; names and addresses
  are resolved by consumers from their own projection of Party.
- **A fact about the party** — it changes when the party's status changes (an authorisation is granted or lapses, a
  contract ends, a region is added): authorised service partner, certified installer, authorised reseller of a
  category. → kept in **Party** as a `Capability` with a `ProductScope` (already in
  `packages/party/src/Capability/OperatingScope/ProductScope.php`) and a validity. "Who may service product X in
  region Y today" is a capability query in Party.
- A commercial agreement between a party and us about a product (purchase terms, a service contract for one
  customer's device) is neither: it belongs to a later module (purchasing, contracts), not to Product or Party.

`ProductPartyLink` is an event-sourced aggregate (stream `product_party_link`), an entity of its own like a
relationship: product definition, `PartyId` (Product's own identifier of a party, `PublishedLanguage\PartyId`), a role
and a validity (both ends inclusive). An invalidation only shortens it. A link references the definition, not a version,
and stays when the definition is withdrawn: who manufactured a product remains a fact of its history.

- The role (`ProductPartyRole`: `manufacturer`, `brand-owner`, `importer`, …) is Product's vocabulary, a lower-case
  name with hyphens. It is **not** a role of the party in Party: a party that manufactures a product need not be
  described as a manufacturer anywhere else, so roles are never checked against Party.
- A link is created only when the configured `ProductPartyLinkDefiningPolicy` allows it, against a
  `ProductPartyLinkGraph` (in a deployment `DbalProductPartyLinkGraph`). `ProductPartyLinkPolicies::defaults()`: the
  product is published during the link (`ProductPublished`), the party is known (`PartyKnown`), the same party is not
  linked in the same role twice for overlapping periods (`NoDuplicateLink`). Customer rules: the role vocabulary
  (`RoleVocabulary`) and at most n parties in a role (`LimitOfPartiesInRole`, for example one brand owner).
- "Known" means registered in Party, as far as Product's own record (`product_known_parties`) says. `KnownParties`
  receives `public.party.person_registered` and `public.party.organization_registered` over the Distributed Bus,
  deduplicated by their public id, on Product's `product.party_events` DBAL channel, and keeps only the party id, its
  kind, the version and the moment of registration (in UTC). A link to a party registered a moment ago may be rejected
  until the event arrives; the caller retries ([ADR 0005](../../../adr/0005-product-references-parties.md)).
- Product knows only the parties registered after its queue was bound to Party's events (the outbox drops an event
  nobody subscribes to): Product's consumer is deployed before Party first publishes. In an installation where Party
  already holds parties, Party re-publishes its registrations to Product as a post-deploy step
  ([ADR 0010](../../../adr/0010-initial-state-of-a-new-consumer-of-public-events.md)), otherwise links to those
  parties are rejected for good.
- Product's own history is re-published to a consumer deployed later, Catalog first of all (`ProductHistory`, every
  public event of Product, `RepublishablePublicEvents`).
- Links are not flagged for review: Party publishes no event for the removal of a party. Flagging is added when it does.
- Unlike relationships, links stay when the definition is withdrawn: relationships between products are information
  and recommendations that end with the product, while who manufactured a product remains a fact of its history. The
  queries of parties and products of a party may therefore return a withdrawn product (`versionValidAt` tells);
  `partiesOfComponents` follows composition edges, which end with the withdrawal.
- `NoDuplicateLink` and `LimitOfPartiesInRole` read the read model, so two concurrent additions of links (different
  streams) can both pass; the risk is accepted as for cycles of relationships.
- Queries (`ProductQueriesGateway`, on `ProductPartyLinksProjection`, valid at a moment): the parties of a product
  (by role), the products of a party (by role), and the parties behind every component of an assembly down to the last
  level, for example the manufacturers of the pen's refill, spring, barrel and clip.

## Published language

- Gateways: `ProductDefinitionGateway` (`defineDraft`, `discardDraft`, `publishVersion`, `withdraw`, `draftOf`);
  `ReadModel\ProductQueriesGateway` (`versionValidAt`, `versions`, `definitionsValidAt` by kind and part of the name),
  answered from the synchronous `DefinitionVersionsProjection`; `ProductRelationshipGateway` (`add`, `invalidate`) and
  the graph queries of `ProductQueriesGateway` (`components`, `whereUsed`, `relatedProducts`); `ProductPartyLinkGateway`
  (`add`, `invalidate`) and the link queries of `ProductQueriesGateway` (`partiesOf`, `productsOf`,
  `partiesOfComponents`); `FeatureValuesValidator`.
- Public events: `public.product.product_type_version_published`, `public.product.package_type_version_published`,
  `public.product.product_type_withdrawn`, `public.product.package_type_withdrawn`, with JSON schemas and examples in
  `packages/product-contract/schema/public-event/` (shared definitions in `product.definitions.json`). Published
  versions carry the full definition (event-carried state), so consumers do not need to call back; drafts are not
  published.
  `public.product.product_relationship_added` and `public.product.product_relationship_invalidated`;
  `public.product.product_party_link_added` and `public.product.product_party_link_invalidated` (the party as its id,
  the role from Product's vocabulary).
- HTTP API (target): `/product/v1/product-types`, `/product/v1/product-types/{id}/versions`,
  `/product/v1/package-types`, `/product/v1/product-types/{id}/feature-values/validate`,
  `/product/v1/relationships`, `/product/v1/product-types/{id}/components`, `/product/v1/product-types/{id}/where-used`,
  `/product/v1/product-types/{id}/parties`, `/product/v1/product-types/{id}/components/parties` (manufacturers of
  the components of an assembly).

## Dependencies

- Party (asynchronous, ACL): product–party links hold Product's own `PartyId`; Product keeps a record of the parties
  Party registered, from Party's public events, to check them
  ([ADR 0005](../../../adr/0005-product-references-parties.md)). Only Party's event schemas are shared: Product's
  consumer-side contract test reads their examples, and Product's suite runs in CI when they change.
- Consumers: Catalog (published versions and withdrawals of definitions since phase 3a; manufacturer and brand on
  offers, cross-sell and replacement hints, spare parts in phase 3c), Syndication, later Pricing and CRM.

## Status

| Assumption | Status |
|---|---|
| Product type, package type, features with constraints, applicability | ✅ |
| Configuration-based factory for types and constraints | ✅ |
| Feature values validator in the published language | ✅ |
| `Quantity\Unit` used by `ProductType` | ✅ in `packages/common` (`ByDomain\ArchIM\Quantity`) |
| Persistent definitions (the JSON file repository is removed) | ✅ phase 2a: event-sourced `ProductDefinition` with hand-written converters |
| Versioning and publication workflow | ✅ phase 2a: draft → publish → withdraw, versions valid by date, read model; review not modelled |
| Public events of published definitions with JSON schemas and contract tests | ✅ phase 2a, consumer side with a stand-in Catalog |
| Architecture tests (published language, other packages use only it) | ✅ `phparkitect.php`, `PublishedLanguageBoundaryTest`, `ArchitectureTest` |
| Product relationships: commercial and structural types, defining policies, graph read model | ✅ phase 2b: `ProductRelationship`, default and customer policies, components exploded, where-used, related products, clean-up after a withdrawal |
| Product–party links | ✅ phase 2c: `ProductPartyLink`, Product's role vocabulary, default and customer policies, known parties from Party's registrations, parties of a product, products of a party, parties of an assembly's components; no flagging for review (no removal event in Party) |
| Party capabilities scoped to products (service partner, reseller) | 🟡 `ProductScope` exists in Party; product identifiers are plain strings |
| History re-published to a consumer deployed later | ✅ `ProductHistory`, `RepublishablePublicEvents`; Party's registrations re-published to Product reach `KnownParties` ([ADR 0010](../../../adr/0010-initial-state-of-a-new-consumer-of-public-events.md)) |
| HTTP API, deployment unit | ⬜ |

## Open points

- **Decided (2026-11-26): definitions are event-sourced** with immutable published versions
  ([ADR 0009](../../../adr/0009-event-sourced-product-definitions-with-immutable-versions.md)).
- Units and quantities live in `packages/common` (`ByDomain\ArchIM\Quantity`), also for component quantities.
- Review before publication (who approves a draft) is not modelled; add it when a customer needs it.
- **Decided (2026-11-24): composition stays a simple relationship** — `CONSISTS_OF` with a quantity and unit, no
  variants (a component valid only for some feature values of the assembly) and no effectivity by serial number or
  batch. Next evolution step, only when a named requirement appears: a dedicated structure model (bill of materials
  with variant conditions and effectivity) next to the relationships, introduced as a parallel model.
- Role vocabulary of product–party links per customer (manufacturer, brand owner, importer, responsible person):
  configured with `RoleVocabulary`; without it any well-formed role is accepted.
- Flagging links for review when a party is removed waits for Party to publish the removal of a party; the removal
  may arrive before the registration and then needs a tombstone with its version.
- Deployment unit (`product-app`): its migration creates `enqueue` and `ecotone_deduplication` next to the model's
  tables, and `ecotone:deduplication:remove-expired-messages` is scheduled for Product, the first module using
  `#[Deduplicated]` ([outbox](../../engineering/outbox.md#operations)).
- "Which of our products contain parts from manufacturer X" (products of a party, then where-used up to the top) is not
  a query yet.
- `ProductScope` in Party holds product identifiers as strings; align it with `ProductIdentifier` values and decide
  how a capability follows a product that is replaced (`REPLACED_BY`).
- Import of definitions and structures from customers' systems goes through [Syndication](./syndication.md), which
  calls Product's API.
