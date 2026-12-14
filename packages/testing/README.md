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
- `ArchIM\Testing\ShortReceiveTimeout`: an integration bootstrap passes its extension objects through `of()`, so that
  the DBAL and AMQP channels among them wait half a second for a message instead of Ecotone's ten seconds, and a run
  ending when no message is left does not wait for nothing on an empty channel.
- `ArchIM\Testing\DistributedBusConsumer`: `drain()` consumes the messages waiting for a service on the Distributed
  Bus, in runs of half a second until RabbitMQ reports its queue empty. Ecotone declares that channel itself, with its
  ten seconds, and a run ending when no message is left cannot be limited in time.
- `ArchIM\Testing\Behat\Assert`: the assertions of Behat contexts, named as PHPUnit's. PHPUnit's own `Assert` needs
  the configuration its runner registers to write a failure, and under Behat ends in a `TypeError` instead; these say
  what was expected and found, with a diff, and throw `ExpectationFailed`. `ArchIM\Testing\Behat\Schemas` is
  `JsonSchemaContract` for them: a payload not matching its schema lists where.

It brings Ecotone's AMQP support (`ecotone/amqp`, `enqueue/amqp-ext`), so a package requiring it needs the `amqp`
extension.

## Documentation

- [Module conventions][module-conventions]: test tiers and where test helpers live.
- [Public events][public-events]: the contract tests of public events and Distributed Bus messages.

## License

Apache License 2.0: see the `LICENSE` file.

[module-conventions]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/module-conventions.md
[public-events]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/public-events.md
