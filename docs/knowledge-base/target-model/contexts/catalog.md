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

- Product (Customer-Supplier): consumes `public.product.*_version_published` and keeps a projection of the definitions
  it references; validates feature-based criteria through that projection.
- Product relationships and product–party links (from Product's public events): cross-sell and upgrade hints
  (`COMPLEMENTED_BY`, `UPGRADABLE_TO`), replacements of withdrawn products (`REPLACED_BY`), spare parts and
  accessories, manufacturer and brand shown on an offer.
- Party (ACL): names of manufacturers, brands and suppliers referenced by `PartyId`, kept in a projection of Party's
  public events; authorised service partners for an offer from Party's capabilities.
- Later: Assets (asset references per entry), Pricing (price components instead of amounts).

## Status

Not started. Planned after Product reaches its first deployable release ([roadmap](../roadmap.md)).

## Open points

- One-to-one or one-to-many between catalog entries and product definitions as the default for ArchIM customers.
- Localisation model: text per locale on the entry, or a separate translation workflow.
- Search engine: PostgreSQL full-text first; a dedicated engine (for example OpenSearch) only when a named
  requirement appears.
