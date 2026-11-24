# Testing strategy

The kind of test follows the kind of logic and the maturity of the model; boundary decisions are protected by architecture tests.

## Principles

- Choose the kind of test according to the kind of logic and the maturity of the model.
- Transformations are tested output-based, without mocks, as a black box — the most stable kind of test.
- In an aggregate, an output-based test implicitly tests state; a stable getter for tests is not a tragedy.
- Integration and orchestration are tested integration-based (stubs, mocks), while the component computing the next step is tested separately, output-based.
- A read model is tested through its state.
- In-memory replacements are used only where the adapter has no logic; complex queries are stubbed or tested against a database in a container.
- Mocks between modules are introduced only once boundaries have stabilised — otherwise they set decisions in concrete.
- A separation decision is protected by an architecture test.
- Variable processes map to acceptance tests, not to modules.
- On the context map, record the problem class and the test strategy.

## In ArchIM

- Test tiers and tooling per package are described in [module conventions](../engineering/module-conventions.md#tests). Each package is tested on its own, because it is released and deployed on its own.
- Contracts between modules (public events, HTTP APIs) are verified by contract tests on the provider side; boundaries between packages are protected by architecture tests.
