# archim/product

The Product archetype of [ArchIM](https://github.com/ByDomain/ArchIM): the office of definitions. It answers what can be
offered, what it consists of, how products relate to each other and which parties stand behind a product. It knows
nothing about campaigns, channels or customers; those belong to the modules that use its definitions.

## What it answers

- Which product types and packages exist, and which features may vary within which constraints?
- Are these feature values valid for this product type, and is this selection valid for this package?
- Which version of a definition was valid on a given day, and what replaced what?
- When does a definition apply?
- What does a product consist of, and where is a component used?
- Which products complement, replace, substitute or are compatible with this one?
- Which parties stand behind a product (manufacturer, brand owner, importer), and since when?

## What it provides

- Product and package definitions with typed features and their constraints, validated in the model, and applicability
  rules.
- Immutable versions: a draft is published as the next version, valid from a business date; a change is a new version,
  and a withdrawal ends the definition.
- Relationships between products (composition, replacements, complements, compatibility) and links between products and
  parties in roles, each with a validity.
- Read models of versions, relationships and links, and public events that carry the full published definition, so that
  consumers never need to call back.
- Parties are known from Party's public events, through Product's own identifier of a party.

## Documentation

- [Product in the target model][product]: model, examples, published language and decisions.
- [Using a module][using-a-module]: wiring, database, processes and integration.
- [`archim/product-contract`][product-contract]: the JSON Schemas of Product's messages.
- Decisions: [product references parties][adr-0005], [immutable versions of definitions][adr-0009].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/using-a-module.md
[product]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/product.md
[product-contract]: https://github.com/ByDomain/ArchIM/tree/master/packages/product-contract
[adr-0005]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0005-product-references-parties.md
[adr-0009]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0009-event-sourced-product-definitions-with-immutable-versions.md
