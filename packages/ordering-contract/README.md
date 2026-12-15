# archim/ordering-contract

The contract of the messages of [ArchIM](https://github.com/ByDomain/ArchIM)'s Ordering module
([`archim/ordering`][ordering]): a JSON Schema (2020-12) for every message it publishes or accepts from other
deployments, each with its `title`, `description` and `examples`, and the OpenAPI definition of its HTTP API. It
contains no code of the module and has no dependencies.

## What it provides

- `schema/public-event/`: one schema per public event, named after it (`public.ordering.….json`), and the definitions
  they share.
- `schema/distributed/`: one schema per command or reply over the Distributed Bus, named after its routing key, and the
  definitions they share.
- `api/openapi.yaml`: the HTTP API, `/ordering/v1` (OpenAPI 3.0).
- `ArchIM\Contract\Ordering\OrderingContract`: the directories and the definition as constants, so that tests find
  them wherever the package is installed.

## How it is used

Only in tests, so it is required in `require-dev`: by Ordering itself, to check what it sends and accepts, and by every
consumer, to check what it reads from Ordering and sends to it. A schema's relative `$ref` resolves against its `$id`
(`https://archim.bydomain/schema/ordering/…`), which a validator maps to the schema's own directory.

A schema changes only compatibly (a new optional field); a breaking change is a message with a new name.

## Documentation

- [Ordering in the target model][card]: what each message means.
- [Public events][public-events] and the decision on [contract packages][adr-0013].

## License

Apache License 2.0: see the `LICENSE` file.

[ordering]: https://github.com/ByDomain/ArchIM/tree/master/packages/ordering
[card]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/ordering.md
[public-events]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/public-events.md
[adr-0013]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0013-message-contracts-in-packages-of-their-own.md
