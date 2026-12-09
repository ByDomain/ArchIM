# archim/testing

Test helpers shared by the modules of [ArchIM](https://github.com/ByDomain/ArchIM). A module requires it in
`require-dev`; no library code uses it.

## What it provides

- `ArchIM\Testing\FlowTestSupportMother`: Ecotone Lite set up for a module's tests, with the shared kernel's converters
  and infrastructure, in memory unless a test asks for the database or asynchronous endpoints.
- `ArchIM\Testing\JsonSchemaContract`: contract tests against the JSON Schemas of a module's messages, which carry
  their own `examples`. Relative `$ref`s resolve against the schema's directory.
- `ArchIM\Testing\Token\TestIssuer`: an OpenID Connect issuer for the scenarios of the apps, without a provider
  running: RS256 access tokens of a subject for an audience, valid from a clock's now, its key set, and forged tokens
  signed with a key it never published.
- `ArchIM\Testing\Kernel\InstalledPackagesRoot`: the project root of a bundle's test kernel in the monorepo, where
  Ecotone sees the packages as an installing application does, without their `tests/`.

## Documentation

- [Module conventions][module-conventions]: test tiers and where test helpers live.
- [Public events][public-events]: the contract tests of public events and Distributed Bus messages.

## License

Apache License 2.0: see the `LICENSE` file.

[module-conventions]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/module-conventions.md
[public-events]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/public-events.md
