# archim/product

The Product archetype of [ArchIM](https://github.com/ByDomain/ArchIM): the office of definitions. It answers what can be
offered, what it consists of and how products relate to each other. It knows nothing about campaigns, channels,
customers or the parties behind a product; those belong to the modules that use its definitions.

## What it answers

- Which product types and packages exist, and which features may vary within which constraints?
- Are these feature values valid for this product type, and is this selection valid for this package?
- Which version of a definition was valid on a given day, and what replaced what?
- When does a definition apply?
- What does a product consist of, and where is a component used?
- Which products complement, replace, substitute or are compatible with this one?

## What it provides

- Product and package definitions with typed features and their constraints, validated in the model, and applicability
  rules.
- Immutable versions: a draft is published as the next version, valid from a business date; a change is a new version,
  and a withdrawal ends the definition.
- Relationships between products (composition, replacements, complements, compatibility), each with a validity.
- Read models of versions and relationships, and public events that carry the full published definition, so that
  consumers never need to call back.
- No upstream: Product follows no other module's events. The parties behind a product are
  [`archim/product-attribution`][product-attribution]'s.

## Documentation

- [Product in the target model][product]: model, examples, published language and decisions.
- [Using a module][using-a-module]: wiring, database, processes and integration.
- [`archim/product-contract`][product-contract]: the JSON Schemas of Product's messages.
- Decisions: [immutable versions of definitions][adr-0009], [product attribution as a module of its own][adr-0021].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/using-a-module.md
[product]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/product.md
[product-contract]: https://github.com/ByDomain/ArchIM/tree/master/packages/product-contract
[adr-0009]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0009-event-sourced-product-definitions-with-immutable-versions.md
[adr-0021]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0021-product-attribution-module.md
[product-attribution]: https://github.com/ByDomain/ArchIM/tree/master/packages/product-attribution
