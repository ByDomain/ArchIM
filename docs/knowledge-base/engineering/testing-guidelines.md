# Testing guidelines

These are the testing guidelines for ArchIM packages: what makes a test useful, at which level to write it, how to structure it, how to use test doubles, how to test infrastructure, and which kinds of tests do more harm than good. Every practice is written for PHP, PHPUnit and Ecotone; some end with an **Example**.

Automated tests support the team: they give fast feedback while changing code, protect against regressions, and document behaviour. Because every module is released and deployed on its own, the automated suite of a package is its release gate; exploratory and acceptance testing by people complements it, it does not replace it.

Related documents: [the testing strategy per problem class](../modeling/16-testing-strategy.md); [changing existing code safely](./changing-existing-code.md); [parallel models and switching](./parallel-models-and-switching.md); [module conventions](./module-conventions.md).

## Foundations

### FIRST: fast, independent, repeatable, self-validating, timely

**What.** A good test is fast (unit tests in milliseconds, integration tests in seconds, the whole suite in minutes), independent (its result does not depend on other tests or their order), repeatable (same code and data give the same result every time), self-validating (it ends with a clear pass or fail, with no manual inspection of logs or the database afterwards) and timely (written together with the code, ideally before it).

**When.** Always; these properties are what make developers actually run the suite before pushing.

**How.** Keep slow dependencies out of the fast path; build each test's state in the test itself; control time and random identifiers; make every expectation an assertion.

**Pitfalls.** A suite that takes half an hour stops being run locally and broken code gets pushed. A test that says "afterwards check the table manually" is not a test. A test that sometimes fails is worse than no test, because the team learns to ignore red builds.

### Readability first

**What.** Tests are read many more times than they are written. A reader should see within seconds what is being tested, in which starting state, with which operation, and what is expected.

**When.** Always, and especially for tests that will fail months later in front of someone who did not write them.

**How.** A name that states the behaviour, a short arrange section built from mothers and builders, one visible act line, and assertions expressed in domain terms. Move HTTP, JSON and container boilerplate into base classes and helpers so the test body stays at one level of abstraction. Treat test code as first-class code: refactor it when it grows.

**Pitfalls.** Mixing levels of abstraction (business setup next to raw HTTP headers and JSON parsing) in one test body; hiding the system under test among fifty lines of setup; helpers so generic that the reader must open five files to understand one test.

### Prove that the test can fail

**What.** A test that has never been red has not proven anything. A test can pass because it checks a default value, because an assertion never executes, because an expected exception is swallowed, or because the test is never run at all.

**When.** For every new test, and for every helper that asserts on behalf of tests.

**How.** After writing the test, break the production code on purpose (comment out the logic, invert a condition) or invert the assertion, and watch the test fail with a meaningful message; then restore. For helpers that expect an exception, call `self::fail()` after the `try/catch`, never inside the `try`. Let the runner tell you about tests that assert nothing (`beStrictAboutTestsThatDoNotTestAnything`) and make sure every test method is discoverable (a `test` prefix or the `#[Test]` attribute).

**Pitfalls.** `self::fail()` throws `PHPUnit\Framework\AssertionFailedError`, which extends `\RuntimeException`; inside a `try { … } catch (\Throwable)` that accepts `\RuntimeException`, the failure is caught and the test passes. PHPUnit's own `expectException()` protects itself against this; hand-written helpers do not. A method named `shouldCreate()` without `#[Test]` is silently not a test. With Behat, an undefined step does not fail the run unless `--strict` is used. PHPUnit's `Assert` fails under Behat with a `TypeError` of PHPUnit's configuration registry, which only its runner fills, instead of the failure's message: Behat contexts, and the helpers they call, use `ArchIM\Testing\Behat\Assert`, named the same, and check payloads against JSON Schemas with `ArchIM\Testing\Behat\Schemas` rather than `JsonSchemaContract`.

**Example.** A helper that expects a command to fail must keep `self::fail()` outside the `try`:

```php
private function sendExpectingException(FlowTestSupport $ecotone, object $command, string $exceptionClass = \RuntimeException::class): void
{
    try {
        $ecotone->sendCommand($command);
    } catch (\Throwable $exception) {
        self::assertInstanceOf($exceptionClass, $exception);

        return;
    }

    self::fail(sprintf('Expected %s to be thrown.', $exceptionClass));
}
```

### Tests as documentation and as a learning tool

**What.** Well-named tests are living documentation: they show how the code really behaves, not how someone once described it. Writing tests against existing code is also the cheapest way to learn it: the test shows which preconditions a behaviour needs, how errors are signalled, and what the system does when nothing happens.

**When.** When documenting rules that matter to the business, when onboarding into an unfamiliar module, and before changing code you do not fully understand.

**How.** Name tests after behaviour in domain language; keep scenario tests readable enough to show to a domain expert; when exploring, write a test, run it, and record what you learned as assertions. Data sets agreed with the business can be pasted into tests almost verbatim.

**Pitfalls.** Documentation that only lives in a wiki drifts; tests that mirror implementation structure document the structure, not the behaviour.

## Choosing the level of a test

### Unit, integration and end-to-end (small, medium, large)

**What.** A unit (small) test runs in one process, in milliseconds, with no database, network or framework container; the unit can be a class or a cluster of classes. An integration (medium) test checks how our code works with something else: the container wiring, the database, the broker, an HTTP client, a serializer; it runs on one machine. An end-to-end (large) test runs a whole business scenario through the deployed entry point.

**When.** Business rules and calculations → unit. Wiring, persistence, serialization, messaging, HTTP → integration. A handful of critical business paths → end-to-end.

**How.** Decide what can break and pick the cheapest test that can catch that break. Unit tests alone cannot show that the application starts or that data survives a round trip through PostgreSQL; integration tests alone make failures slow to locate.

**Pitfalls.** 100% unit coverage of getters and an application that does not boot; end-to-end tests used as the main safety net, which makes the build slow and failures hard to diagnose.

### The shape of the test portfolio depends on the module

**What.** The pyramid (many unit, fewer integration, few end-to-end) fits modules with real domain logic. A module that maps HTTP to the database with no rules has nothing to unit test; its portfolio is a rectangle or only integration tests.

**When.** When deciding how to test a new module, and when reviewing a module whose tests "look wrong".

**How.** Rule-heavy code (pricing, VAT, quantities, policies) → many output-based unit tests. CRUD and read models → integration tests through the database and the API. Orchestration → a few integration tests for the flow, with the decision logic extracted and unit-tested.

**Pitfalls.** Writing mock-only unit tests for a controller that calls a repository, which only verifies that mocks were called; criticising a CRUD module for "not following the pyramid".

### Test at the height of observable behaviour

**What.** Tests target behaviour that a client of the code can observe through its public API: a returned value, a recorded event, a state readable through a query, an HTTP response. Above that height the structure can change freely without touching the tests. Private methods are not tested directly.

**When.** Always; it is the main condition for refactoring safely.

**How.** Find the most stable interface above the code you are going to change (a gateway, a command handler, a service, an endpoint) and write the test there. Assert through the same public API (load the aggregate through the gateway, query the read model) rather than peeking into tables or properties. Change either production code or test code in one step, not both (the climber rule: one hand always holds); when a refactoring must change the observable API, do it consciously and keep the test values the same. If important logic sits in a private method that you want to test in isolation, it belongs in its own class.

**Pitfalls.** One test class per production class couples tests to today's structure and cements bad boundaries: when classes are split or merged, the tests must be rewritten together with the code and protect nothing. Tests that reference internal classes (an entity behind a service) make that class hard to remove later.

### Lower the height after extraction, then prune

**What.** A change in legacy code often starts with a high-level integration test; after the logic has been extracted into a self-contained object, the same rules can be tested directly with fast unit tests, and some of the high-level tests become redundant.

**When.** After an extraction or a new model has stabilised.

**How.** Copy the high-level scenarios to unit tests of the extracted object and remove stubs and database setup from them. Then keep only what the high-level test protects uniquely, typically one happy path through persistence and any side effects the object cannot see. Use the cheaper unit tests to cover many more edge cases.

**Pitfalls.** Keeping every duplicate out of attachment ("it took work to write"); deleting everything at once and losing the persistence round-trip check.

### Keep slow and unstable suites separate

**What.** Tests that are slow by nature or depend on something outside our control (a sandbox, an external service, long mutation runs) do not belong in the suite that runs on every merge request.

**When.** When a test needs a third-party sandbox, or when a run takes far longer than the main suite.

**How.** Put such tests in a separate group or job and run them on a schedule or on demand; keep the main suite deterministic.

**Pitfalls.** A flaky external dependency blocking all merges; a "slow" group that nobody ever runs.

### Regression tests at the lowest possible level

**What.** When a bug is found (in development, during acceptance testing, or on production), the fix comes with a test that fails before the fix, written at the lowest level that can reproduce it.

**When.** For every bug fix.

**How.** Reproduce with a unit test if the bug is in a rule; with an integration or functional test if it is in wiring, persistence or the API. Keep the failing data as a named data-provider case.

**Pitfalls.** Relying on a separate, late "regression phase" to catch it again; adding an end-to-end scenario for a bug in a calculation.

## Anatomy of a test

### Arrange, act, assert: one act, no conditionals

**What.** Each test has a setup (given), exactly one operation under test (when), and verification (then). Even when a framework merges them syntactically, the three parts exist.

**When.** Always for unit and integration tests. End-to-end tests may repeat act/assert pairs when the setup is expensive, which is still better than tests depending on each other.

**How.** Separate the three sections with blank lines; the act should usually be one line. If you need an `if` or a loop over cases in a test, split it into several tests or a data provider.

**Pitfalls.** Several act/assert cycles in one unit test (it is really several tests); conditionals that make some assertions run only sometimes.

**Example.**

```php
// Sketch: an Ecotone Lite test of the Party aggregate (packages/party)
#[Test]
public function should_emit_personal_data_updated_event_when_data_changes(): void
{
    $ecotone = $this->bootstrapEcotone();
    $gateway = $ecotone->getGateway(PersonGateway::class);
    $partyId = PartyId::random();
    $gateway->register(new RegisterPerson(partyId: $partyId, personalData: PersonalData::from('John', 'Smith')));
    $ecotone->discardRecordedMessages();

    $gateway->updatePersonalData(new UpdatePersonalData(partyId: $partyId, personalData: PersonalData::from('Jane', 'Doe')));

    self::assertEquals(
        [new PersonalDataUpdated(partyId: $partyId, personalData: PersonalData::from('Jane', 'Doe'))],
        $ecotone->getRecordedEvents(),
    );
}
```

### One naming convention

**What.** A test name says what should happen, under which condition, and why it matters. The convention is shared by the whole repository, so moving between modules does not mean learning a new style.

**When.** For every new test; old tests are renamed when touched.

**How.** Mark every test method with the `#[Test]` attribute, imported with `use PHPUnit\Framework\Attributes\Test;`, and never with a `test` prefix. Use `snake_case` methods with a `should_…` sentence, e.g. `should_reject_a_start_not_greater_than_the_last_used_number`. Name test classes `…Test`. Name data providers after the data they provide, with a `_provider` suffix, never after the test that consumes them.

**Pitfalls.** `testSomething`, `test1`, names describing the implementation (`calls_repository_save`); a method that looks like a test but has no `#[Test]` attribute, which PHPUnit silently skips; `#[Test]` without the `use` import, which resolves to a non-existent class in the test's namespace and is silently ignored as well; a docblock `@test` annotation, which PHPUnit 12 and later ignore; a test name that collides with a `TestCase` method (e.g. `name()`, which is final) or with a data provider of the same class.

### Builders and object mothers

**What.** Object mothers and builders create valid domain objects with sensible defaults, so a test only states what is relevant to it. For event-sourced aggregates the mother translates builder state into the events that produce that state.

**When.** As soon as the same object is created in more than a couple of tests, or its constructor has more than a few arguments.

**How.** Defaults produce a valid object with unique identifiers; `with…()` methods change one aspect; `build()` returns the object; `buildAndPersist()` stores it through the same mechanism production uses (events into Ecotone, or the ORM). Keep mothers per bounded context so they do not grow into one god fixture.

**Pitfalls.** Defaults that read the system clock or random data that make failures non-reproducible; mothers that insert rows "through the back door" which production never produces; one shared fixture class that every test depends on.

### Fixture placement and base classes

**What.** Setup that is specific to one test lives in that test; setup shared by a class lives in `setUp()` or private helpers; setup shared by many classes lives in a base class or a trait.

**When.** When the same arrange block appears in several tests or classes.

**How.** Prefer composition (mothers, traits with a narrow purpose) over deep inheritance; keep base classes about infrastructure (container, connections, authentication) and leave domain setup to mothers. Release resources and restore global state in `tearDown()`.

**Pitfalls.** Base classes that build everything for everybody, so each test pays for setup it does not need and the reader cannot see what matters.

### No ordered tests and no shared mutable state

**What.** No test relies on another test having run first, and no test leaks state (static properties, singletons, rows, queues, files) into the next one.

**When.** Always.

**How.** Create the state each test needs in its own arrange section. Never use `#[Depends]` to pass state between tests. Run the suite in random order so hidden dependencies surface.

**Pitfalls.** A static cache that makes the second test see the first test's data; tests that pass in the IDE one by one and fail in the suite (or the reverse).

### Unambiguous assertions and assertion objects

**What.** When an assertion fails, the message should say what went wrong without opening the test. An assertion checks only what the act changed, plus the preconditions the test relies on.

**When.** Always; assertion objects pay off when several tests assert the same domain property.

**How.** Prefer `assertEquals` on whole value objects or lists of events over many field-by-field checks; add a message where the default would be cryptic. Wrap technical assertions in an assertion object with domain-named methods that can be chained. For JSON responses use pattern matching for generated values (`@uuid@`, `@string@`). When a test depends on preexisting state (a row, a projection), assert that state in the arrange section, so a broken setup does not produce a false pass.

**Pitfalls.** `assertTrue($expected->equals($actual))`, which fails with "false is not true"; a helper whose name sounds like an assertion but that does not assert (or asserts only in some branches); asserting only `assertResponseIsSuccessful()` for an endpoint whose body matters.

### Prefer output-based tests, then state, then interaction

**What.** Output-based tests check the returned value; state-based tests check the state after the operation; interaction-based tests check which messages were sent to collaborators. Output-based tests are the most stable and produce the fewest false results.

**When.** Use output where the code returns something; state where it only changes state (aggregates, read models); interaction only where the effect is a message to another component that the unit test must not execute (sending to a queue, calling an external system).

**How.** In Ecotone, a command handler's output is the list of recorded events (`getRecordedEvents()`), which makes most aggregate tests output-based. Read models are tested through their state. Interaction is verified at module boundaries (gateways, external clients).

**Pitfalls.** Verifying that a logger was called instead of verifying the behaviour on error; interaction tests on internal collaborators that freeze the implementation.

### Data providers with named cases

**What.** When many scenarios call the same code and differ only in data, one parameterised test with a data provider replaces copy-pasted tests.

**When.** For rules with many input combinations, boundary values, permission matrices, and regression cases.

**How.** Use `#[DataProvider]` with a static provider that yields named cases (`yield 'customer without consent' => [...]`) or `#[TestWith]` for short inline cases. The case name appears in the failure output, so make it describe the situation. Large data sets agreed with the business can live in fixture files. Keep failing production data, anonymised, as named regression cases.

**Pitfalls.** Unnamed numeric cases (`data set #7`); providers that compute expected values with the same logic as the production code; one provider that mixes unrelated behaviours.

### Controlled time

**What.** Code that depends on "now" is tested with a clock the test controls; otherwise results depend on the date the test runs, and boundary dates cannot be tested.

**When.** Whenever a rule depends on dates, deadlines, validity periods, or timestamps that end up in assertions.

**How.** Inject a clock (Ecotone's `EcotoneClockInterface` or `Psr\Clock\ClockInterface`) and use a fixed clock with an explicit date in tests; for older methods that call `new \DateTimeImmutable()` directly, add a parameter or a clock dependency while keeping the existing contract. Pin timestamps that Ecotone adds to messages. Keep dates in UTC.

**Pitfalls.** A fixed clock frozen at "now" instead of at an explicit date still depends on the run date; tests that pass all year and fail on 29 February or at midnight.

## Test doubles

### Stubs, mocks, and the two schools

**What.** A stub returns prepared data so the test can run (incoming dependency); a mock records calls so the test can verify an outgoing interaction. In the classical school the unit is a cluster of real objects and doubles replace only shared or slow dependencies (database, network, clock); in the mockist (London) school every collaborator is doubled.

**When.** Use the classical approach by default; double a collaborator when it is slow, non-deterministic, external, or belongs to another layer (infrastructure, another module). A useful heuristic: mentally inline the collaborator into the class; if only readability suffers, use the real object; if a new responsibility or layer appears (sending events, I/O), use a double.

**How.** Prefer hand-written fakes for ports with simple behaviour (`StaticUuidGenerator`, `FixedClock`, in-memory repositories); use `createStub()` when only return values matter and `createMock()` with `expects()` only when the interaction is the behaviour under test.

**Pitfalls.** Testing the mock: stubbing a collaborator and asserting the stubbed value comes back through a class that only delegates. Over-mocking: mocking value objects, collections or framework internals. Partial mocks and spies, which usually hide a class with too many responsibilities.

### Constructor injection and wrapping static or global calls

**What.** A class that receives its collaborators through the constructor can be tested with doubles; a class that creates them inside or calls static methods cannot.

**When.** Whenever a dependency is slow, external, or non-deterministic.

**How.** Inject dependencies via the constructor (Symfony autowiring does the rest). Wrap static calls, global functions, `new \DateTimeImmutable()`, `Uuid::uuid4()` and third-party facades in a small interface we own, and inject it. Trusted, pure library functions (string utilities) do not need wrapping.

**Pitfalls.** Field injection or service locators in production code; a wrapper that leaks the library's types to callers.

### Do not mock what you do not own

**What.** Mocking a third-party API (an HTTP client, a filesystem library, an ORM) encodes our assumptions about it; when the library changes, the mocks keep passing while production breaks.

**When.** Whenever a test wants to mock a vendor class.

**How.** Put an adapter we own in front of the library, mock or fake the adapter in domain tests, and test the adapter itself in an integration test against the real library (with its own test tooling, such as Guzzle's `MockHandler`, or a real server).

**Pitfalls.** Deep mock graphs of vendor objects; needing to mock a library is often a sign that domain code talks to it directly.

### Loosest sufficient argument matching, and `never()` sparingly

**What.** An interaction expectation should be as loose as the behaviour allows: check that a command of the right type with the right identifier was sent, not every field, unless the exact value is the point. Asserting that something did not happen is valuable only when that absence is a business property.

**When.** Use exact values in the one test that is about that value; use type or callback constraints elsewhere. Use `never()` for properties like "no money is transferred twice" or "nothing is persisted on rejection".

**How.** `self::isInstanceOf()`, `self::callback()` focusing on the relevant fields; one test per important exact value.

**Pitfalls.** Over-specified mocks that fail when a label is renamed, leading to hundreds of edits for a business-neutral change; adding `never()` checks for every other method by reflex.

### Mocks do not return mocks

**What.** A mock that returns another mock (or a stub returning a stub) mirrors a chain of calls through an object graph and breaks the law of Demeter in the test.

**When.** Whenever such a chain appears in a test.

**How.** Give the first collaborator a method that answers the business question directly, and stub that method.

**Pitfalls.** Tests that break whenever an internal structure is reorganised.

### Tests that know internal classes

**What.** A test that asserts on an internal entity behind a service makes that entity part of the tested contract.

**When.** Accept it consciously when there is no observable alternative for an assertion, and plan to remove it once one exists.

**How.** Prefer asserting through a query, a read model or a gateway; if the internal class must be used, isolate that knowledge in one helper so it can be changed in one place.

**Pitfalls.** After the refactoring the internal class can no longer be removed or reshaped without rewriting tests; this is one of the ways tests start protecting the current, wrong boundaries.

## Testing infrastructure

### Container and Ecotone slices

**What.** Integration tests of wiring should start only the part of the application they need: a slice of the container or a selected set of Ecotone handlers, built from the production configuration rather than hand-assembled.

**When.** For tests of handlers, projections, sagas and gateways; full kernel boots for HTTP and end-to-end tests.

**How.** Bootstrap Ecotone Lite with exactly the classes under test and their collaborators (`withClassesToResolve()`), register every aggregate and projection the test touches, and feed history with `withEventsFor()`. Inject only the dependencies the test needs; if a test needs twenty-five, the design is telling you something. For Ecotone wiring changes also run `docker compose exec php bin/console lint:container`, because static analysis does not see messaging wiring.

**Pitfalls.** Hand-written test configuration that diverges from production; booting the whole kernel to test one calculation.

### Controllers

**What.** A controller is an adapter: it deserialises the request, checks access, delegates to a command or a gateway, and maps the result to an HTTP response. Its test verifies exactly that, over the HTTP layer.

**When.** For every endpoint: status codes, permission checks, validation errors, response shape.

**How.** Send requests through the application kernel (no real port is needed) and assert status and body. Where the application side is expensive or slow to run, stub or mock it (command bus, gateway); a few black-box tests may go through the whole stack for critical paths. In ArchIM these tests are Behat scenarios of the module's bundle, run through the kernel with the Symfony extension for Behat and with `--strict`, so that an undefined step fails the run ([module conventions](./module-conventions.md#tests)). They do not stub the gateways: a gateway is the module itself, cheap to run on a database of the scenarios' own, emptied before each one, and the response is built from the module's read model.

**Pitfalls.** Calling the controller as a plain object, which skips routing, deserialisation and security; duplicating all domain rules in controller tests; a controller that is hard to test without the whole backend usually does too much.

### HTTP clients, including failures and timeouts

**What.** A client of an external API must be tested not only for the happy path but for connection errors, timeouts, empty or malformed responses and error statuses, and the behaviour on failure must be a deliberate business decision.

**When.** For every outgoing HTTP integration.

**How.** Test the client adapter in isolation with a programmable fake server or handler (Guzzle `MockHandler` with `ConnectException`, `RequestException`, a 500 response, invalid JSON). Never rely on library default timeouts; configure them and test that a hanging call ends. Tests against a vendor sandbox belong in a separate, scheduled job.

**Pitfalls.** Only the success case tested; a missing timeout that makes production requests hang; asserting log lines instead of the resulting behaviour.

**Example.** The connection-error path of an HTTP client, with the transport replaced at the handler level:

```php
#[Test]
public function should_report_a_connection_issue_when_the_provider_is_unreachable(): void
{
    $client = new Client(['handler' => HandlerStack::create(new MockHandler([
        new ConnectException('Connection timed out', new Request('POST', '/api/v1/products/import')),
    ]))]);
    $converter = new ExternalCatalogClient($client, new NullLogger());

    $this->expectException(ExternalCatalogUnreachable::class);

    $converter->import('catalogue-feed');
}
```

### Database fidelity

**What.** Persistence code is tested against the same database engine and version as production; dialect emulators and in-memory databases hide real behaviour (types, constraints, JSON operators, locking).

**When.** For repositories, projections, DBAL queries, migrations and anything relying on database semantics.

**How.** Run PostgreSQL in a container, apply the real migrations before the suite, and verify behaviour rather than schema details (a migration tool does not need its own tests; a query that relies on a constraint is tested through behaviour). In-memory repositories are fine for domain tests where the adapter has no logic.

**Pitfalls.** SQLite or hand-written in-memory repositories standing in for complex queries; tests that write rows directly in a shape production never produces.

### Per-test data and parallel-safe assertions

**What.** Each test creates its own data with unique identifiers, and asserts on its own data, so tests can run in any order and in parallel.

**When.** For every test that touches a shared resource (database, queue, cache, filesystem).

**How.** Generate identifiers per test (`Uuid::uuid4()`, Faker), never hard-code a business key that another test also inserts, and verify the arranged state before acting. If a resource cannot be reset, assert relative changes ("the counter increased by one" and "this entry is present") instead of absolute ones ("there is exactly one row"). Do not delete other tests' data in cleanup code.

**Pitfalls.** Two tests inserting the same company number; a count assertion that passes because another test added a row at the same time.

### Backward-compatible migrations

**What.** A schema change should keep the previous application version working, so that the code can be rolled back without rolling back the database: add before you remove, rename in several releases, keep old columns until no code reads them.

**When.** For every migration that renames, drops or changes the meaning of a column or table.

**How.** Expand (add new structures, write both), migrate data, switch reads, contract (remove old) in a later release. Never modify an existing migration; create a new one.

**Pitfalls.** A rename in one migration that makes the previous image fail after a rollback.

### Messaging: in memory for the domain, a real broker for adapters

**What.** Domain logic that sends messages is tested with in-memory channels; the integration with the broker (serialisation, routing, channel names, consumer configuration) is tested against a real broker.

**When.** In-memory for handlers and sagas; a real broker for channel configuration and serialisation of messages crossing process boundaries.

**How.** In Ecotone Lite, keep asynchronous modules skipped for domain tests so handlers execute in-process; enable asynchronous endpoints and run the channel explicitly with a bounded `ExecutionPollingMetadata` when the asynchronous behaviour itself is under test; use an AMQP-backed channel when the broker integration matters.

**Pitfalls.** An in-memory test channel that never serialises the message, so a broken converter passes; producer and consumer using different channel or routing names, which no single-side test notices.

### Contract tests instead of unverified stubs

**What.** A stub of another system written by the consumer reflects what the consumer believes the provider does. A contract test verifies the same expectations against the provider (or its published schema), so the stub cannot drift from reality. Contract tests verify communication (endpoints, fields, serialisation, channel names), not business logic.

**When.** For every external system we stub in tests, and for published events and definitions consumed by other modules.

**How.** Keep the contract (request/response examples, JSON schema, event payload examples) in one place; verify it on the provider side, and generate or validate the consumer-side stubs from it. Where the provider is outside our control, at least validate our stub fixtures and real recorded responses against the provider's schema, and keep a scheduled check against a sandbox if one exists.

**Pitfalls.** Hand-written mock servers that silently diverge; contracts duplicating business scenarios, which makes them expensive to maintain; deleting an endpoint from the contract together with the code.

### Event schema compatibility

**What.** A stored or published event is a contract; old payloads must still deserialize after the event class changes (new fields with defaults read by the converter, or a new event name for a change the converter cannot read; see [module conventions](./module-conventions.md#inside-a-package)).

**When.** Whenever an event class changes, especially public events in a package's `PublishedLanguage/`.

**How.** Keep a fixture of the previous payload shape and assert that it converts to the current event with the expected defaults; one test per older shape.

**Pitfalls.** A converter fallback (`$payload['field'] ?? …`) that nobody exercises until a projection replay hits old events.

## Specific techniques

### Testing exceptions

**What.** A test that expects an exception must fail when nothing is thrown, and must check that the right exception was thrown for the right reason.

**When.** For every negative scenario: rule violations, invalid input, technical failures.

**How.** Use `$this->expectException(SpecificException::class)` just before the act, or a helper that calls `self::fail()` after the `try/catch`. Throw specific domain exceptions (here `DomainException` with a `DomainErrorCode`) and assert the code, not the full message text. Ask first whether the business outcome needs an exception at all; a rejected result may be a return value.

**Pitfalls.** Expecting `\RuntimeException` or `\Exception`, which a null dereference or an unrelated failure in the arrange step also satisfies; asserting the exact message, which breaks on rewording; the `fail()`-inside-`try` trap described in [prove that the test can fail](#prove-that-the-test-can-fail).

### Asynchronous and concurrent code

**What.** Asynchronous code is tested for liveness (eventually the right thing happens) and safety (nothing wrong ever happens, invariants hold under interleaving). Failure in a background step is a scenario too.

**When.** For asynchronous handlers, projections, sagas and anything guarded by optimistic locking.

**How.** First make the logic pass a sequential test. For liveness, drive the asynchronous channel explicitly or poll with a bounded timeout; never `sleep()` a fixed time. For safety, force the interleaving deterministically (an interceptor that injects the competing command at the critical point) instead of hoping threads collide. Do not assert the order of results that have no defined order. Test what happens when the background step throws.

**Pitfalls.** Fixed sleeps that make the suite slow and still flaky; tests that pass only because a previous test left state behind; assertions made before the asynchronous work finished.

### Architecture tests

**What.** Rules about dependencies between layers and modules are checked automatically, so a boundary decision does not erode one import at a time.

**When.** For every boundary decision that matters (module A must not depend on module B's internals, the domain must not depend on infrastructure).

**How.** Express rules as code (phparkitect rules, or reflection-based PHPUnit tests), start with a baseline of existing violations, block new ones. Verify that the rule fails when you add a forbidden dependency on purpose.

**Pitfalls.** Allowlists that are widened to make the build green; rules that are defined but not run.

### Characterization tests and "nothing changed" assertions

**What.** A characterization test records what existing code does today, without judging whether it is right: run the behaviour, take the result, and turn it into the assertion. When a rule violation is signalled by silence (the operation simply does nothing), the observable behaviour is "nothing changed", and the test asserts exactly that.

**When.** Before changing code that has been in production for a long time and whose rules are not fully known.

**How.** Arrange the state through production paths, run the observable behaviour, assert the current result; check that the test goes red when the code is broken. For silent rejections, capture the observable state before the act and assert it is identical after (and that no events were recorded).

**Pitfalls.** Freezing a bug as "expected" without marking it; a characterization test that is green from the start and never seen red.

### Comparison tests: old against new

**What.** When a new implementation must produce the same results as the old one (a rewritten report, a new model next to the old one), a test runs both on the same input and compares the outputs.

**When.** When building a replacement alongside the existing path before a switch.

**How.** Arrange realistic data once, run both implementations, assert equality of results (normalised where order or formatting legitimately differs).

**Pitfalls.** Comparing after both were changed; comparing only on trivial data.

### Build state through production paths

**What.** Test state is created the way production creates it: through commands, gateways or recorded events, not by inserting rows or calling setters that production never uses.

**When.** For integration, functional and behavioural tests.

**How.** For event-sourced aggregates feed events with `withEventsFor()` and trigger projections; for services send commands. Back-door inserts are acceptable as a conscious, temporary shortcut (for example a database snapshot for a model that is about to be replaced), and must be cleaned up afterwards.

**Pitfalls.** Back-door setup that couples tests to tables and entity setters, which must all be rewritten when the model is split.

### Mutation testing

**What.** A mutation tool changes production code in small ways (flips a comparison, removes a call, changes a boundary) and reruns the tests; a mutant that survives shows a missing test, often a boundary value, even at 100% line coverage.

**When.** Periodically, for rule-heavy code where a missed boundary costs money or trust.

**How.** Run Infection with `--only-covering-test-cases` on selected namespaces, review surviving mutants, and add tests for the meaningful ones. Requires a deterministic suite (controlled time and identifiers). In ArchIM: `composer mutation` for every library package, or `composer mutation -- <package>` for one, on the unit tier; the reports are in `var/infection/<package>/`, and `.github/workflows/mutation.yml` runs it nightly ([ADR 0022](../../adr/0022-mutation-testing-with-infection.md)). Infection does not remove attributes nor change SQL strings, and code reached only by integration tests is not mutated: rules held there are still proven by hand mutations, which mutation testing complements and does not replace.

**Pitfalls.** Running it on every merge request (too slow, especially with database tests); a minimum score set before the surviving mutants are reviewed, or one that blocks merge requests; chasing equivalent mutants.

### Coverage is a signal, not a target

**What.** Line and branch coverage show what is certainly untested; they do not show what is well tested.

**When.** Look at coverage when reviewing a module or a change, to find untested branches.

**How.** Read the uncovered branches of the code you change; complement with mutation results for rule-heavy code. Do not write tests for getters to raise the number.

**Pitfalls.** Mandatory thresholds that push people to test trivial code or someone else's code; reading high coverage as "safe".

## End-to-end and behavioural tests

### Few end-to-end tests, at API level, with a DSL

**What.** End-to-end tests are slow, hard to debug and prone to false results, so there are few of them: only the scenarios whose failure would hurt the business. They go through the API, not a GUI, and read like the business process thanks to a small domain-specific language of steps.

**When.** For key business paths and for acceptance criteria written with the product owner; less important behaviour is covered by unit, integration and contract tests.

**How.** Keep HTTP, JSON and setup details inside step implementations; generate unique data per scenario; avoid asserting texts that change often; wait for asynchronous effects by running the channel or polling with a timeout, never by sleeping a fixed time; reuse expensive setup through backgrounds rather than through dependent scenarios.

**Pitfalls.** An end-to-end test for every feature; retry tooling that reruns failing scenarios until they pass; scenarios that pass because a fallback answered when a component was down.

### Gherkin only with the business

**What.** Gherkin is worth its cost when business people write or read the scenarios; otherwise the string-to-method mapping is overhead without benefit.

**When.** For acceptance criteria owned by the product owner; developer-facing tests stay in PHPUnit.

**How.** Keep step phrases in business language, reuse steps across features, and document available steps.

**Pitfalls.** Developers writing Gherkin for themselves; steps that leak technical details ("the row exists in table x").

## Design feedback

### Test first, with two loops

**What.** Writing the test first turns testing into a design activity: you decide what you want to achieve, how to verify it and how to name it before deciding how. The outer loop is a failing acceptance test of the feature; the inner loop is red-green-refactor on the units that emerge from it.

**When.** For new behaviour with known requirements. Spikes and throwaway prototypes may skip it; tests are added if the prototype stays.

**How.** Start with the simplest positive case, then the negative ones; check that each new test fails for the right reason and that the failure message is useful; refactor with green tests.

**Pitfalls.** Acceptance tests built on mocks that pass while the core logic is still a `TODO`; treating test-first as "write a test, then any code".

### Listen to the tests

**What.** A test that is hard to write points at a design problem: too many dependencies, hidden dependencies created inside the class, logic buried in private methods, a controller doing too much, a missing seam for time.

**When.** Whenever arranging a test takes more effort than the behaviour it checks, or a negative case cannot be written.

**How.** Refactor the production code to make the test easy (extract a class, inject a dependency, return a decision instead of performing side effects) rather than adding cleverer test machinery.

**Pitfalls.** Partial mocks, reflection into private state, and global setters added to work around the design.

### Seams and sprout classes in legacy code

**What.** A seam is a place where behaviour can be changed for a test without editing the code there (an overridable method, an injected interface, a constructor parameter). A sprout class is a new, fully tested class that holds new logic, called from untested legacy code instead of adding an `if` to it.

**When.** When the code to change has no tests and hard dependencies (constructors that connect to the database, singletons, static calls).

**How.** Add a second constructor or parameter that accepts the dependency while keeping the existing one; extract an interface from a concrete dependency; write the new rule test-first in a sprout class and call it from the legacy place. Start testing at the highest point in the call stack that reaches the changed code.

**Pitfalls.** Global setters on singletons that make parallel tests interfere; leaving temporary seams in place forever.

## Flaky tests

### Fix or delete flaky tests

**What.** A test that fails intermittently without a code change destroys trust in the whole suite.

**When.** As soon as a test fails without a related change.

**How.** Reproduce with the same random seed (`--order-by=random --random-order-seed=…`) and in parallel; look for system time, random data, shared state, unordered results and missing waits. Fix the cause; if the test cannot be made deterministic and its value is low, delete it and cover the behaviour at another level.

**Pitfalls.** Rerunning the pipeline until green; marking tests as skipped and forgetting them.

## Catalogue of bad tests

Each of these happens in real projects; read new tests with this list in mind.

- **No assertion.** The test runs code and checks nothing; it passes as long as no exception is thrown. With `beStrictAboutTestsThatDoNotTestAnything="true"` PHPUnit reports it as risky; keep the flag on in `phpunit.xml.dist`. A construction smoke test in legacy code is acceptable only as a temporary step, with `expectNotToPerformAssertions()` stating the intent.
- **Assertion hidden in a non-asserting helper.** A helper named like an assertion that returns early, asserts only in one branch, or calls a method that is not an assertion. Typical cases: an "assert errors" helper that passes when nothing was thrown, or a helper that swallows its own `self::fail()`. Read every assertion helper once with "can this fail?" in mind.
- **Testing the mock.** Stubbing a collaborator and asserting that the stubbed value comes back through a class that only delegates; the test proves that the mocking library works.
- **Over-mocking.** Mocking lists, value objects, static utilities and vendor classes; the test is longer than the code and breaks on every refactoring.
- **Order dependence through static or shared state.** A static cache, a singleton, or rows left by a previous test make results depend on order. Random order (`executionOrder="random"` in `phpunit.xml.dist`) and per-test database resets catch most of it.
- **Tests that silently never run.** A method without the `test` prefix and without `#[Test]`; a package without its own `phpunit.xml.dist` or missing from the suites of the root one; a Gherkin feature not listed in the suite paths, or a step that is undefined in a run without `--strict`. Check that a new test appears in the runner output.
- **Interaction tests of logging.** Asserting that a logger received a message instead of asserting the outcome of the error path.
- **Fixed sleeps.** Waiting a fixed time for asynchronous work; slow when it works, flaky when it does not.
- **Tests depending on the run date.** A system clock, `new \DateTimeImmutable()` or a fixed clock without an explicit date in code whose result depends on the date.

## A note on manual testing

Exploratory testing, usability checks and acceptance by users cannot be automated and are not replaced by this document; they happen before a module release on a staging environment. Automated tests exist so that what reaches that stage is already correct as far as the team can verify.
