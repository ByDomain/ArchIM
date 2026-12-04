# Product

A product type is the description of something that can be offered — its features, constraints, metadata and composition — kept separate from the instances created when it is actually ordered or produced.

## Principles

- A product type (description, template) is separate from an instance (occurrence). What counts as a type and what as an instance depends on perspective; for services the instance comes into being only when it is ordered.
- A product is a carrier of logic: it decides which process to start after the sale, how to bill it, and which data to collect. Services, instalments, reminders and even notifications can be products.
- Relationships between products can encode a process.
- A feature is a type with a name and a constraint, plus a validated value in the instance; validation happens in the model. A feature is potential variability; metadata is identity.
- A package and a product implement a common interface (composite). The set of products in a package is a set of possible choices with selection rules (min..max, if→then).
- Product type, catalogue entry and Inventory are three separate worlds.
- Domain vocabulary may be used in the product model as long as the separation between definition and instance is preserved.

## In ArchIM

**Status: implemented in part** in `packages/product` (namespace `ArchIM\Product`). Product is the foundation of the PIM side ([roadmap](../target-model/roadmap.md)).

- Composite: `Product` is the component interface, `ProductType` the leaf and `PackageType` the composite with a `PackageStructure` of named `ProductSet`s and `SelectionRule`s (`isSubsetOf`, `single`, `optional`, `required`, `and`, `or`, `not`, `ifThen`).
- `ProductType` has an identifier (`UuidProductIdentifier`, `TextualProductIdentifier`), name, description, preferred unit, a `ProductTrackingStrategy` (`UNIQUE`, `IDENTICAL`, `INDIVIDUALLY_TRACKED`, `BATCH_TRACKED`, …), feature types, metadata and an applicability constraint.
- Features: a `ProductFeatureType` is a name, a value type and a `FeatureValueConstraint` (allowed values, numeric, decimal and date ranges, regex, unconstrained); a `ProductFeatureInstance` cannot be created with an invalid value. The published `FeatureValuesValidator` checks a free-form set of values and reports issues instead of throwing.
- Definitions can be built from configuration by `ProductTypeFactory/ConfigurableProductTypeFactory.php`. They are kept by the event-sourced `ProductDefinition` with immutable published versions valid by date ([ADR 0009](../../adr/0009-event-sourced-product-definitions-with-immutable-versions.md)).

Gaps and target: review before publication; product relationships as separate entities with a closed vocabulary — the commercial types of the archetype plus structural ones for composition (`CONSISTS_OF` with quantities, `SPARE_PART_FOR`, `ACCESSORY_FOR`); product–party links (manufacturer, brand owner) are not Product's but [Product attribution](../target-model/contexts/product-attribution.md)'s, while service partners and resellers are capabilities in Party; a published query API; and a separate Catalog for offers. See [the Product card](../target-model/contexts/product.md) and [Catalog](../target-model/contexts/catalog.md).
