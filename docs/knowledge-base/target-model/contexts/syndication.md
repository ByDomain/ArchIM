# Syndication

Specific PIM module for integration: it delivers catalog content to external channels (e-commerce platforms,
marketplaces, partners' feeds) in their formats, and brings product data from customers' systems (ERP, spreadsheets,
supplier feeds) into ArchIM through the owners' APIs. It is the anticorruption layer between ArchIM and the outside
world, so that no channel's taxonomy or format leaks into Product or Catalog.

## Main questions

- What has to be sent to channel X, mapped to its taxonomy and format?
- What did the channel accept or reject, and why?
- What came in from an import, how was it mapped, and what failed validation?

## Model

- A channel connection holds the mapping from ArchIM's language (product features, catalog categories) to the
  channel's attributes and categories. Mappings are data and versioned.
- An export run and an import run are processes (Ecotone sagas) with a state, a result per item and a retry; they
  are integration and transformation problems, not aggregates with contention.
- Imports never write into another module's storage: they call Product's and Catalog's HTTP APIs and report the
  validation issues those return.

## Dependencies

Downstream of Catalog and Product (public events) and, for imports, a client of their HTTP APIs. ACL towards every
external system.

## Status

Not started. The first channel connector is chosen together with the first customer ([roadmap](../roadmap.md)).
