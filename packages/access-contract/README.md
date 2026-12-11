# archim/access-contract

The contract of the messages of [ArchIM](https://github.com/ByDomain/ArchIM)'s Access module
([`archim/access`][access]): a JSON Schema (2020-12) for every message it publishes or accepts from other deployments,
each with its `title`, `description` and `examples`, and the OpenAPI definition of its HTTP API. It contains no code of
the module and has no dependencies.

## What it provides

- `schema/public-event/`: one schema per public event, named after it (`public.access.….json`), and the definitions
  they share.
- `schema/distributed/`: the commands Access accepts over the Distributed Bus, named after their routing key
  (`access.replace_permission_catalogue.json`, the catalogue of permissions a module's app sends at every deploy).
- `api/openapi.yaml`: the HTTP API, `/access/v1` (OpenAPI 3.0).
- `ArchIM\Contract\Access\AccessContract`: the directories and the definition as constants, so that tests find them
  wherever the package is installed.

## How it is used

Only in tests, so it is required in `require-dev`: by Access itself, to check what it sends and accepts, and by every
module, to check what it reads from Access and the catalogue it sends. A schema's relative `$ref` resolves against its
`$id` (`https://archim.bydomain/schema/access/…`), which a validator maps to the schema's own directory.

A schema changes only compatibly (a new optional field); a breaking change is a message with a new name. The HTTP API
changes as [Changing the HTTP API][http-api-changes] says: a breaking change is a new version of the endpoint.

## Documentation

- [Identity and access in the target model][card]: what each message means.
- [Public events][public-events] and the decision on [contract packages][adr-0013].

## License

Apache License 2.0: see the `LICENSE` file.

[access]: https://github.com/ByDomain/ArchIM/tree/master/packages/access
[card]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/identity-and-access.md
[public-events]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/public-events.md
[adr-0013]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0013-message-contracts-in-packages-of-their-own.md
[http-api-changes]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/http-api-changes.md
