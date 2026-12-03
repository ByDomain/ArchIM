# archim/product-contract

The contract of the messages of [ArchIM](https://github.com/ByDomain/ArchIM)'s Product module
([`archim/product`][product]): a JSON Schema (2020-12) for every message it publishes or accepts from other deployments,
each with its `title`, `description` and `examples`. It contains no code of the module and has no dependencies.

## What it provides

- `schema/public-event/`: one schema per public event, named after it (`public.product.….json`), and the definitions
  they share.
- `ArchIM\Contract\Product\ProductContract`: the directories as constants, so that tests find the schemas wherever the
  package is installed.

## How it is used

Only in tests, so it is required in `require-dev`: by Product itself, to check what it sends and accepts, and by every
consumer, to check what it reads from Product and sends to it. A schema's relative `$ref` resolves against its `$id`
(`https://archim.bydomain/schema/product/…`), which a validator maps to the schema's own directory.

A schema changes only compatibly (a new optional field); a breaking change is a message with a new name.

## Documentation

- [Product in the target model][card]: what each message means.
- [Public events][public-events] and the decision on [contract packages][adr-0013].

## License

Apache License 2.0: see the `LICENSE` file.

[product]: https://github.com/ByDomain/ArchIM/tree/master/packages/product
[card]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/product.md
[public-events]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/public-events.md
[adr-0013]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0013-message-contracts-in-packages-of-their-own.md
