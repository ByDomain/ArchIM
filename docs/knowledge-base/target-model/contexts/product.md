# Product

Generic upstream module: the "office of definitions". It answers what can be offered, what it consists of, how
products relate to each other — and knows nothing about campaigns, channels, customers or the parties behind a
product. The base of the PIM side. Archetype: [Product](../../archetypes/product.md).

## Main questions

- Which product types and packages exist, and which features may vary within which constraints?
- Are these feature values valid for this product type? Is this selection valid for this package?
- Which version of a definition was valid on day X, and what replaced what?
- When does a definition apply (applicability constraints)?
- What does this product consist of (components, sub-assemblies, quantities), and where is this component used?
- Which products complement, replace, substitute or are compatible with this one?

## Model

### Definitions

- `ProductType` (leaf) and `PackageType` (composite) implement `Product`. Features are types with constraints; values
  are validated in the model. Applicability is a composable constraint evaluated against an `ApplicabilityContext`;
  its numbers (`greaterThan`, `lessThan`, `between`) are decimal strings (`-12.5`) compared exactly, whatever the
  number of their decimal places; a value of the context that is not such a number satisfies none of them, nor does
  any value a `between` whose minimum is above its maximum.
- A definition (`ProductDefinition`, event-sourced, stream `product_definition`) has a stable identity and immutable
  **versions** ([ADR 0009](../../../adr/0009-event-sourced-product-definitions-with-immutable-versions.md)). A draft is
  defined and redefined (`DefineDraft`, at most one draft), then **published** (`PublishVersion`) as version `n + 1`
  valid from a business date; a published version is never changed, a change is a new version. Version `n` is valid
  until the next version's `validFrom` or the withdrawal (`WithdrawDefinition`, final; the same withdrawal again
  changes nothing), exclusive. The definition is the consistency unit only for "one draft at a time" and "versions
  follow each other in time". Its kind (product or package type) is fixed by its first draft. Review before publication
  is not modelled yet.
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
| **Product–party link** | which party stands behind the product? | manufacturer, brand owner, importer, authorised service partner | not in Product: [Product attribution](./product-attribution.md) or a capability in Party, depending on whose fact it is | eventual |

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
- The manufacturer of each component is a product–party link of that component, not of the pen, kept in
  [Product attribution](./product-attribution.md). The pen may have its own manufacturer link as well.
- Questions this answers through the relationship read model: "what is the pen made of, down to the last level",
  "which products use spring S-2". "Which manufacturers supply components of the pen" combines composition edges with
  product–party links: Product attribution answers it from its own record of Product's compositions.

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
  the component's unit), where-used of a component, directly or up to the top assemblies, related products by type, and
  a relationship by its id as it was added (a symmetric one from its `from`). The tables the policies read are created
  by the module's migration, before the first relationship.

### Product–party links

The parties behind a product (manufacturer, brand owner, importer) are not Product's: they live in
[Product attribution](./product-attribution.md), a module of their own over Product and Party
([ADR 0021](../../../adr/0021-product-attribution-module.md), superseding
[ADR 0005](../../../adr/0005-product-references-parties.md)). Product has no upstream: it follows no other module's
events. Product's own history is re-published to a consumer deployed later, Catalog and Product attribution first of
all (`ProductHistory`, every public event of Product, `RepublishablePublicEvents`).

## Published language

- Gateways: `ProductDefinitionGateway` (`defineDraft`, `discardDraft`, `publishVersion`, `withdraw`, `draftOf`);
  `ReadModel\ProductQueriesGateway` (`versionValidAt`, `versions`, `definitionsValidAt` by kind and part of the name),
  answered from the synchronous `DefinitionVersionsProjection`; `ProductRelationshipGateway` (`add`, `invalidate`) and
  the graph queries of `ProductQueriesGateway` (`components`, `whereUsed`, `relatedProducts`);
  `FeatureValuesValidator`.
- Public events: `public.product.product_type_version_published`, `public.product.package_type_version_published`,
  `public.product.product_type_withdrawn`, `public.product.package_type_withdrawn`, with JSON schemas and examples in
  `packages/product-contract/schema/public-event/` (shared definitions in `product.definitions.json`). Published
  versions carry the full definition (event-carried state), so consumers do not need to call back; drafts are not
  published.
  `public.product.product_relationship_added` and `public.product.product_relationship_invalidated`. The link events
  `public.product.product_party_link_*` of `v0.1.0` are gone: Product attribution publishes its own
  ([ADR 0021](../../../adr/0021-product-attribution-module.md)).
- HTTP API `/product/v1` (`packages/product-symfony-bundle`, definition in
  `packages/product-contract/api/openapi.yaml`): one resource per definition, whatever its kind,
  `/definitions/{productId}` (the value of its identifier; a UUID in lower case). `PUT`/`GET`/`DELETE …/draft` (the body
  is the whole definition in its published shape, `product.definitions.json`; the first draft defines the definition,
  `201`, and fixes its kind; the same draft again changes nothing), `POST …/versions` publishes the draft (`validFrom`),
  `PUT …/withdrawal` (`withdrawnFrom`), `GET …/versions`, `GET …/versions/{n}`, `GET /definitions/{productId}?validAt=`
  (the version valid then, now unless given), `GET /definitions?validAt=&kind=&name=&limit=`. The graph at a moment
  (`validAt`, now unless given): `GET …/components?exploded=`, `GET …/where-used?transitive=`, `GET …/related?type=`.
  `POST …/feature-values/validation` checks values by feature name against the version valid at `validAt`, as
  `FeatureValuesValidator` does (issues and the canonical values; a product type only; a missing mandatory feature and a
  name the definition has no feature of are not reported yet, an open point). Relationships under UUIDs clients choose:
  `PUT /relationships/{id}` (`from`, `type`, `to`, `quantity` for `CONSISTS_OF`, `validFrom`, `validTo`; the same
  relationship again `200`, other data `409`, a rule broken `422 refused`), `GET /relationships/{id}`, `PUT
  /relationships/{id}/end` (`validTo`, a business date; an end only shortens it).
- Authorisation of the API (ADR 0007, ADR 0017): an access token for the audience `archim-product`; Product's catalogue
  (`ProductPermissions`): `product.view` (definitions, the graph, values of features; viewer, editor, administrator),
  `product.define` (drafts and relationships; editor, administrator), `product.publish` (publishing and withdrawing;
  administrator), each held everywhere: an editor prepares what an administrator publishes until a review is modelled.

## Dependencies

- None upstream: Product follows no other module's events
  ([ADR 0021](../../../adr/0021-product-attribution-module.md)), enforced by its `ArchitectureTest`.
- Consumers: Catalog (published versions and withdrawals of definitions since phase 3a; cross-sell and replacement
  hints, spare parts in phase 3c), [Product attribution](./product-attribution.md) (published and withdrawn
  definitions, compositions; phase 7), Syndication, later Pricing and CRM.

## Status

| Assumption | Status |
|---|---|
| Product type, package type, features with constraints, applicability | ✅ |
| Configuration-based factory for types and constraints | ✅ |
| Feature values validator in the published language | ✅ |
| `Quantity\Unit` used by `ProductType` | ✅ in `packages/common` (`ArchIM\Quantity`) |
| Persistent definitions (the JSON file repository is removed) | ✅ phase 2a: event-sourced `ProductDefinition` with hand-written converters |
| Versioning and publication workflow | ✅ phase 2a: draft → publish → withdraw, versions valid by date, read model; review not modelled |
| Public events of published definitions with JSON schemas and contract tests | ✅ phase 2a, consumer side with a stand-in Catalog |
| Architecture tests (published language, other packages use only it) | ✅ `phparkitect.php`, `PublishedLanguageBoundaryTest`, `ArchitectureTest` |
| Product relationships: commercial and structural types, defining policies, graph read model | ✅ phase 2b: `ProductRelationship`, default and customer policies, components exploded, where-used, related products, clean-up after a withdrawal |
| Product–party links | ✅ phase 2c; moved to [Product attribution](./product-attribution.md) in phase 7 ([ADR 0021](../../../adr/0021-product-attribution-module.md)) |
| Party capabilities scoped to products (service partner, reseller) | 🟡 `ProductScope` exists in Party; product identifiers are plain strings |
| History re-published to a consumer deployed later | ✅ `ProductHistory`, `RepublishablePublicEvents` ([ADR 0010](../../../adr/0010-initial-state-of-a-new-consumer-of-public-events.md)) |
| HTTP API, deployment unit | 🟡 phase 11d: `/product/v1/definitions` in `product-symfony-bundle` with its OpenAPI definition, authorisation and Behat scenarios (part 1a), relationships, the graph and values of features (1b); `archim_product`, Doctrine Migrations in the bundle, `product-app` (kernel, FrankenPHP image, processes in `compose.yaml`, smoke test next to Access) (1c); published images come with phase 11g |

## Open points

- **Decided (2026-11-26): definitions are event-sourced** with immutable published versions
  ([ADR 0009](../../../adr/0009-event-sourced-product-definitions-with-immutable-versions.md)).
- Units and quantities live in `packages/common` (`ArchIM\Quantity`), also for component quantities.
- Review before publication (who approves a draft) is not modelled; add it when a customer needs it.
- **Decided (2026-11-24): composition stays a simple relationship** — `CONSISTS_OF` with a quantity and unit, no
  variants (a component valid only for some feature values of the assembly) and no effectivity by serial number or
  batch. Next evolution step, only when a named requirement appears: a dedicated structure model (bill of materials
  with variant conditions and effectivity) next to the relationships, introduced as a parallel model.
- Deployment unit (`product-app`): the bundle's migration creates the read models the policies read; `enqueue`, which
  `product.housekeeping` uses, is the kernel's, created by `ecotone:migration:database:setup`
  ([outbox](../../engineering/outbox.md#operations)); the app runs `ecotone:run product.housekeeping` in a process of
  its own, next to the Distributed Bus consumer `product`, the outbox forwarders and the consumers of Access's events
  and of the catalogue.
- `FeatureValuesValidator` leaves out a mandatory feature without a value and a name the definition has no feature of;
  report them as issues when a consumer (Catalog, Syndication, the user interface) needs a complete check.
- `ProductScope` in Party holds product identifiers as strings; align it with `ProductIdentifier` values and decide
  how a capability follows a product that is replaced (`REPLACED_BY`).
- Import of definitions and structures from customers' systems goes through [Syndication](./syndication.md), which
  calls Product's API.
