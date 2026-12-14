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

- `CatalogEntry` (event-sourced, stream `catalog_entry`): own identifier (`CatalogEntryId`, not the product's), the
  product definition it offers (`ProductId`, the `id` of Product's public events; one definition per entry), a
  commercial name and description per locale (`EntryText`; the `Locale` carries the language and optionally the market,
  `pl-PL`), the channels it is offered in (`Channel`, Catalog's vocabulary), a validity (both ends inclusive) and open
  metadata (campaigns, badges, priorities). It refers to the definition, not to a version: the offer shows the version
  valid at the moment asked about, so a new version reaches the offer without touching the entry. Draft → published →
  withdrawn (from a business date, final). A consistency unit only for its own publication state; an entry is created,
  revised and published only for a definition Catalog knows as published during its validity (`OfferableProducts`),
  and published with at least one channel and one text. It is placed in categories of its channels' trees
  (`CategoryRef`: channel and category), checked against the trees' read model (`Categories`). Audience is not
  modelled yet.
- `CategoryTree` (event-sourced, stream `catalog_category_tree`, one per channel): categories with a parent (none for a
  root), a name per locale and a validity (both ends inclusive), revised as a whole, so that the tree is the
  consistency unit of "each category once, under a parent in the tree, no cycle". A category is shown at a moment
  while it and every category above it are valid. Removing a category an entry is placed in is allowed: the entry is
  simply no longer found under it (completeness reports it in phase 3c).
- Completeness per channel is a rule set evaluated against an entry — a transformation, tested output-based
  (`Completeness\Completeness::gaps`). The customer's requirements per channel (`ChannelRequirements`, configured in
  `CompletenessRules`): texts in locales, metadata keys, a place in a category of the channel's tree, parties of the
  product in roles. Each gap is named (`channel`, `text:<locale>`, `metadata:<key>`, `category`,
  `category-gone:<id>` for a place in a category no longer in the tree or not shown, whatever the requirements,
  `party:<role>`); `completeness` answers for an entry and a channel at a moment, `incompleteEntries` lists the
  published entries of a channel with gaps.
- Search is a read model fed by Catalog's own events and by Product's public events; it never decides anything.
  `CatalogQueriesGateway::search` narrows the offer of a channel in a locale at a moment by words (PostgreSQL full
  text in the `simple` configuration, the same for every language, over the entry's name and description in the locale
  and the name of the definition version valid then; web search syntax), a category and the ones below it shown then,
  features of that definition version (the feature exists, has the value among its allowed values or within its
  numeric range: what the definition allows, not the value of an item; a feature with another constraint matches only
  a filter without a value) and entry metadata (every key with its value). `categories` lists a channel's tree shown
  at a moment.
  Queries compute at the moment asked about, without an index of their own yet.
- Catalog's record of Product's definitions (`CatalogProducts`): every published version (number, valid from, name, the
  definition as published) and the withdrawal of a definition, fed by Product's public events on Catalog's own
  `catalog.product_events` channel. A definition Product withdraws takes its entries with it: in the transaction that
  records the withdrawal, each entry existing then is sent to be withdrawn (`product-withdrawn`) from the same moment,
  one message per entry on `catalog.housekeeping` (`EntriesOfWithdrawnProducts`); the offer stops at that moment
  anyway, since no version is valid then. An entry created, revised or published afterwards must end before the
  withdrawal, so none outlives it. Two transactions at READ COMMITTED leave a narrow window: an entry created while the
  withdrawal is being recorded is neither listed nor refused.
- `ProductId` is the `id` of Product's definition events, the `value` of Product's `{type, value}` identifier; the
  anti-corruption layer reading Product's relationships and links in phase 3c maps their `product.value` to it.
- The offer (`CatalogQueriesGateway::offer`): published entries offered in a channel, with a text in a locale, valid at
  a moment and not withdrawn from it, whose definition has a version valid then, with that version's number and name.
  `entriesOf` lists every entry of a definition, the offers a new version reaches; `entry` reads one by its id, with its
  whole content (the one a revision replaces), its state and its withdrawal.

## Published language

- HTTP API `/catalog/v1` (`packages/catalog-symfony-bundle`, definition in `packages/catalog-contract/api/openapi.yaml`;
  the content of an entry and a category tree in the shape the public events carry them in). Entries under UUIDs
  clients choose: `PUT /entries/{id}` (`product`, `texts`, `channels`, `validFrom`, `validTo`, `metadata`,
  `categories`; the first drafts it, `201`, every later one replaces its whole content, `200`, the same content again
  records nothing; another product under its id `409`; a channel, locale, category or metadata key out of its form
  `400`; content breaking a rule of an entry `422 invalid-value`, a rule of the aggregate `422 refused`),
  `GET /entries/{id}`, `PUT /entries/{id}/publication` (once; again `204`, nothing recorded),
  `PUT /entries/{id}/withdrawal` (`withdrawnFrom`, a business date, reason `manual`; again `204`, nothing recorded),
  `GET /entries/{id}/completeness?channel` and `GET /incomplete-entries?channel` (the gaps `channel`, `text:<locale>`,
  `metadata:<key>`, `category`, `category-gone:<category>`, `party:<role>`), `GET /products/{productId}/entries`
  (every entry, whatever its state), `GET /offer` (`channel`, `locale`), `POST /offer/search` (the offer narrowed by
  `text`, `category` with the categories below it, `features` and `metadata`, sent as a body),
  `GET /products/{productId}/related-offers` and `GET /products/{productId}/parties`;
  `GET`/`PUT /category-trees/{channel}` (the whole tree with its `version`; a revision names the version it is
  `basedOn`, null for the first, `201`; based on another one `409`; the tree it already is records nothing, `200`
  whatever `basedOn` says; a tree breaking a rule of trees `422 refused`) and `GET /categories?channel&locale` (what the channel shows then, a parent
  before its children). Every moment asked about is `validAt`, now unless given.
- Authorisation of the API (ADR 0007, ADR 0017): an access token for the audience `archim-catalog`; the catalogue of the
  module `catalog` (`CatalogPermissions`): `catalog.view` (entries, drafts included, their completeness, the offer and
  its search, related offers, the parties of a product, category trees; viewer, editor, administrator), `catalog.edit`
  (drafting and revising entries; editor, administrator), `catalog.publish` (publishing and withdrawing entries,
  revising a channel's category tree, which changes what the channel shows at once; administrator), each held
  everywhere.
- Its port in a deployment (`CatalogAssembly`): the customer's requirements of completeness (`CompletenessRules`), none
  by default; written per channel in the bundle's configuration (`archim_catalog.completeness`: locales, metadata keys,
  a category, party roles) or the application's own service, not both.
- Public events: `public.catalog.catalog_entry_published`, `public.catalog.catalog_entry_changed` (the whole content
  of a published entry) and `public.catalog.catalog_entry_withdrawn` (with the reason), with JSON schemas and contract
  tests; drafts are not published. The content carries the entry's places in categories (`categories`, since phase 3b;
  missing means none). `public.catalog.category_tree_changed` carries a channel's whole tree after each revision. All
  of them are re-published to a consumer deployed later (`RepublishablePublicEvents`, ADR 0010).

## Dependencies

Catalog knows Product, Product attribution and Party only through their public events and, once modules are deployed,
their HTTP APIs; the library never uses their classes. It keeps its own identifiers of the products and parties it
references, and receives their public events as
[module conventions](../../engineering/module-conventions.md#inside-a-package) describe: over the Distributed Bus,
deduplicated, on an internal channel of its own, mapped in its own anti-corruption layer and checked by a
consumer-side contract test on the owner's schema examples.

- Product (Customer-Supplier): consumes `public.product.*_version_published` and keeps a projection of the definitions
  it references; validates feature-based criteria through that projection. Until modules are deployed the public
  events are its only source; Product's HTTP API is added with the runtime.
- Product relationships (from Product's public events on `catalog.product_events`, `ProductConnections`) and
  product–party links (from [Product attribution](./product-attribution.md)'s public events on
  `catalog.product_attribution_events`, `ProductPartyLinks`), each row versioned, so the order of delivery does not
  matter; a row known only by its invalidation is not shown until its addition arrives. `relatedOffers` gives the
  offers of a channel whose definitions Product relates to a product at a moment, by type and direction (cross-sell
  and upgrade hints, replacements of a withdrawn definition, spare parts, accessories, compatible products, read from
  either side when symmetric); `productParties` gives the parties of a product in their roles, with their names then.
  Product attribution is optional: where it does not run, a product has no parties in Catalog, and a channel that
  requires a role is never complete.
- Party (ACL, `CatalogParties` on `catalog.party_events`): names of the parties behind a product, the general name of
  an organization if valid at the moment (one name per use, as in Party: a change replaces it) and the first and last
  name of a person; erased with the person (`personal_data_erased`, ADR 0008), each row versioned. Authorised service
  partners from Party's capabilities are outside the minimal scope (open points).
- Later: Assets (asset references per entry), Pricing (price components instead of amounts).

## Status

Phase 3 of the [roadmap](../roadmap.md#phase-3--catalog-minimal-pim), built first as a library fed only by Product's
and Party's public events; running it is planned with the other modules in
[runtime and deployment](../roadmap.md#phase-11--runtime).

| Assumption | Status |
|---|---|
| Catalog entries referencing definitions, texts per locale, channels, validity, metadata, publication | ✅ phase 3a: `CatalogEntry`, `CatalogEntryGateway` |
| Catalog's record of Product's definitions from its public events | ✅ phase 3a: `CatalogProducts`, consumer-side contract test on Product's schemas |
| Withdrawal of a definition reflected through events only | ✅ phase 3a: `EntriesOfWithdrawnProducts` |
| Offer in a channel and locale at a moment; entries of a definition | ✅ phase 3a: `CatalogQueriesGateway`, on PostgreSQL |
| Public events with JSON schemas and contract tests | ✅ phase 3a, consumer side with a stand-in Syndication |
| Categories per channel, entries in categories | ✅ phase 3b: `CategoryTree`, `CategoryTreeGateway`, `category_tree_changed` |
| Search (PostgreSQL full-text, filters on categories, feature values, metadata) | ✅ phase 3b: `CatalogQueriesGateway::search`, on PostgreSQL |
| Completeness per channel | ✅ phase 3c: `Completeness`, `CompletenessRules`, `completeness`, `incompleteEntries` |
| Relationships and product–party links; names of parties from Party, erased with the person | ✅ phase 3c: `ProductConnections`, `CatalogParties`, `relatedOffers`, `productParties`, consumer-side contract tests on Party's and Product's schemas; links from Product attribution since phase 7 (`ProductPartyLinks`, `ProductAttributionEventsContractTest`) |
| Authorised service partners from Party's capabilities | ⬜ outside the minimal scope: `ProductScope` holds product identifiers as plain strings |
| HTTP API, deployment unit | 🟡 [phase 11d](../roadmap.md#phase-11--runtime): `CatalogAssembly`, `catalog-symfony-bundle` with `/catalog/v1` (entries, publication, withdrawal, the entries of a product, the offer; part 3a), category trees, the search, completeness with its requirements in the bundle's configuration, related offers and the parties of a product (part 3b), its OpenAPI definition, authorisation and Behat scenarios fed with Product's, Product attribution's and Party's public events; `catalog-app`, its own deployment, smoke-tested after Access, Party, Product and Product attribution (3c); published images come with phase 11g |

## Decisions

- An entry refers to a definition, not to a version (2026-11-30): the version shown is the one valid at the moment
  asked about. One definition per entry; several definitions as one experience for the customer are not modelled.
- Texts per locale on the entry (2026-11-30): the locale carries the language and the market; a translation workflow,
  if needed, is a module of its own.
- A definition withdrawn by Product withdraws its entries (2026-11-30), from the same moment and with the reason
  `product-withdrawn`; its replacements are found by `relatedOffers` (`REPLACED_BY`).
- One category tree per channel, revised as a whole (2026-11-30): a tree is edited as one document and checked whole;
  an entry refers to a category by channel and id. A revision is made from the whole tree read with its version in one
  query (`categoryTree`: every category whatever its validity, with all its names; not `categories()`, which shows the
  tree at a moment in one locale), names that version and is refused when another came first
  (`CategoryTreeChangedMeanwhile`), so that two editors never remove each other's categories. Commands per category
  come with large trees or many editors at once.
- Search in PostgreSQL full text, `simple` configuration (2026-11-30): the same for every language, so no stemming;
  a language-aware search waits for a named requirement.

## Open points

- Customer rules for entries (an interface of defining policies, as Product's relationships and links have) come with
  the first named rule of a customer; today the only rule is that the definition is published during the entry and
  not withdrawn before its end.
- Search engine: PostgreSQL full text, computed per query (phase 3b). An index of its own comes when a search of a
  channel takes more than 200 ms at the 95th percentile, or a channel holds more than about 10 000 entries, or a
  language needs stemming: first a GIN index on the expression or a stored `tsvector` per entry and locale, with a
  language configuration per locale; a dedicated engine (for example OpenSearch) only when PostgreSQL no longer serves.
- Feature filters check a value only against allowed values and numeric ranges; matching patterns (`REGEX`), date
  ranges and unconstrained features (any value) waits for a named requirement.
- Audience of an entry (who it is offered to) is not modelled yet.
- Authorised service partners and resellers of an offer from Party's capabilities: `ProductScope` holds product
  identifiers as plain strings, not aligned with Product's identifiers; aligning it comes first.
- Completeness of assets (images, documents) waits for the Assets module.
- Completeness requirements are configured in the runtime (`ConfiguredCompletenessRules`); requirements edited by the
  catalog's users come with a named requirement, as another `CompletenessRules` read from a read model, with no change
  to `Completeness`.
- The names of parties are read by a correlated subquery per row (`CatalogParties::NAME_AT`, on the primary keys);
  a read model of the names shown on offers comes when listing the parties of many products at once takes more than
  200 ms at the 95th percentile.
