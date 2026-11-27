# Catalog

Specific PIM module: the "office of sales". It turns product definitions into offers — what is offered, under which
commercial name and description, in which channel, market and language, to which audience, from when to when — and
answers search and filtering questions over them. Archetypes: [Product](../../archetypes/product.md) (type, catalogue
and inventory are three separate worlds), [Rules and applicability](../../archetypes/rules-and-applicability.md),
[Graphs](../../archetypes/graphs.md) for categories.

## Main questions

- What do we offer in channel X, market Y and language Z today?
- Which offers match these criteria (category, feature values of the definition, validity, campaign metadata)?
- Is this offer complete for its channel (required texts, assets and attributes present)?
- Which offers are affected by a new version of a product definition?

## Model

- `CatalogEntry`: own identifier (not the `ProductIdentifier`), a reference to a published product definition version
  (one-to-one by default; one-to-many only when several definitions are one experience for the customer), display
  name and description per locale, categories, validity, channels and audience, and open metadata (campaigns, badges,
  priorities). A catalog entry is a consistency unit only for its own publication state.
- Categories form a tree or a graph per channel (edges with names and validity).
- Completeness per channel is a rule set evaluated against an entry — a transformation, tested output-based.
- Search is a read model fed by Catalog's own events and by Product's public events; it never decides anything.

## Published language

- HTTP API (target): `/catalog/v1/entries`, `/catalog/v1/entries/{id}/publication`, `/catalog/v1/categories`,
  `/catalog/v1/search`.
- Public events (target): `public.catalog.catalog_entry_published`, `public.catalog.catalog_entry_changed`,
  `public.catalog.catalog_entry_withdrawn`, `public.catalog.category_tree_changed`.

## Dependencies

Catalog knows Product and Party only through their public events and, once modules are deployed, their HTTP APIs;
the library never uses their classes. It keeps its own identifiers of the products and parties it references, and
receives their public events as [module conventions](../../engineering/module-conventions.md#inside-a-package)
describe: over the Distributed Bus, deduplicated, on an internal channel of its own, mapped in its own
anti-corruption layer and checked by a consumer-side contract test on the owner's schema examples (as Product receives
Party's events, [ADR 0005](../../../adr/0005-product-references-parties.md#implementation)).

- Product (Customer-Supplier): consumes `public.product.*_version_published` and keeps a projection of the definitions
  it references; validates feature-based criteria through that projection. Until modules are deployed the public
  events are its only source; Product's HTTP API is added with the runtime.
- Product relationships and product–party links (from Product's public events): cross-sell and upgrade hints
  (`COMPLEMENTED_BY`, `UPGRADABLE_TO`), replacements of withdrawn products (`REPLACED_BY`), spare parts and
  accessories, manufacturer and brand shown on an offer.
- Party (ACL): names of manufacturers, brands and suppliers referenced by `PartyId`, kept in a projection of Party's
  public events; authorised service partners for an offer from Party's capabilities.
- Later: Assets (asset references per entry), Pricing (price components instead of amounts).

## Status

Not started. Phase 3 of the [roadmap](../roadmap.md#phase-3--catalog-minimal-pim): built first as a library fed
only by Product's and Party's public events; running it is planned with the other modules in
[runtime and deployment](../roadmap.md#runtime-and-deployment).

## Open points

- One-to-one or one-to-many between catalog entries and product definitions as the default for ArchIM customers.
- Localisation model: text per locale on the entry, or a separate translation workflow.
- Search engine: PostgreSQL full-text first; a dedicated engine (for example OpenSearch) only when a named
  requirement appears.
