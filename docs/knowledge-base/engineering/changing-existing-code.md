# Changing existing code

These are the team's guidelines for changing code that already runs in production: how to frame a change, how to find its scope, how to carry it out in small reversible steps, which design moves usually pay off, and how to approach read models, concurrency and performance problems. Changes too large for small steps (a new model built next to the old one and switched later) are covered in [Parallel models and switching](./parallel-models-and-switching.md). How to secure a change with tests is covered in [Testing guidelines](./testing-guidelines.md).

Every practice below is a tool, not a rule: fit it to the concrete problem, the module and its history. Each package in `packages/` is a separate bounded context; check the conventions of the package you are working on before applying a pattern from another one.

## Release scope

This shapes how every change below is planned.

- A change is planned with the scope of **one change**. Build, switch and remove are separate releases; do not bundle them. See [Parallel models and switching](./parallel-models-and-switching.md#the-house-approach).
- The repository is a monorepo (`symplify/monorepo-builder`): packages are developed together and tagged together, but every module is deployed on its own (see [module conventions](./module-conventions.md) and the [roadmap](../target-model/roadmap.md)). A tag does not force a deployment of every module; a module is deployed when its code or one of its dependencies changed.
- A change to a module's published language (HTTP API, public events, gateways) is backward compatible within a major version, because other modules are deployed on their own schedule and may still run the previous version. See [HTTP API changes](./http-api-changes.md) and [public events](./public-events.md).
- Feature flags exist only to hide endpoints or models that are not yet available. They are not a runtime switching mechanism and are removed once the feature is released.

Consequences:

- Every switch from an old path to a new one, and every cleanup that removes an old path, is its own small release.
- Keep each release small enough that its effect is obvious and its verification is short.
- The safety of a change comes from the order and size of releases, from tests, and from comparison of old and new behaviour before a switch.
- Post-deploy steps (migrations, projection initialisation or rebuilds, one-off scripts) are listed in the module's release notes. A step missing from the release notes does not happen.

## Framing the change

### Name the problem, and the problem you introduce

- **What:** before choosing a solution, state the concrete problem in one sentence. For every candidate solution, name the problem it solves and the new problem it introduces.
- **When:** at the start of every non-trivial change, and again whenever a new option appears during the work.
- **How:**
  - Write the problem in business or operational terms: "validation of X is repeated in N places and changes with every new sales channel", "users retry the change of Y until it succeeds", not "the class is ugly".
  - List at least two candidate solutions. For each, write "solves …, introduces …". A database trigger, a code review rule or a utility class all solve something and all introduce something (hidden logic, an organisational dependency, a dumping ground).
  - Match the class of solution to the class of problem: a consistency problem needs encapsulation, an availability problem needs different transaction boundaries, a read performance problem needs a different read path.
- **Pitfalls:** a "best practice" applied without naming the problem it solves; comparing only one option (the first option is usually burdened by preference, see [Comparing options, ADRs, reversibility](../modeling/10-comparing-options-adrs-reversibility.md)).
- **In this repository:** ADRs in `docs/adr/` record this reasoning, together with what the decision would solve and which risk it would open.

### Refactor for a concrete need

- **What:** refactoring is an investment and needs a return. Improve code because an upcoming change will be cheaper or safer, not for its own sake.
- **When:** a business requirement is coming to this area, the area changes often, or its defects cost real money or time.
- **How:**
  - Ask: has this code changed recently, is a change planned, is the change one-off or recurring, how many places does it touch (2 or 22)?
  - If the code is stable and nothing is planned, leave it, even if it breaks DRY. Duplicated logic is a problem only when every change has to be remembered and repeated in many places.
  - If a deadline forces a quick hack (for example a regulatory date), take it consciously as debt and write down the consequence and the alternative.
- **Pitfalls:** "art for art's sake" on stable code; a refactoring whose cost cannot be explained to the people who pay for it.

### Solve only the named problem

- **What:** once the problem is named, stop when it is solved. Other smells found on the way are noted, not fixed in the same change.
- **How:** after each step, check whether the problem still exists. If it is gone, stop, even if the code is not yet pretty. Accept "not ideal, but better".
- **Pitfalls:** a refactoring spiral that ends with half the system modified; a class that became bigger is acceptable if the problem was consistency, not size.
- **In this repository:** a release has the scope of one change (see [Release scope](#release-scope)), so scope creep also breaks the release plan.

### Simulate a future requirement against the interface

- **What:** test a proposed interface by imagining a realistic future requirement and checking whether it changes only the implementation or also the interface.
- **How:**
  1. Collect realistic changes from stakeholders, the backlog and the history of the area (a new market, a new sales channel, a new expiry rule).
  2. For each, walk through the change without implementing it: which public methods would change, which clients would notice?
  3. If clients would have to change for a likely requirement, refine the interface now.
- **Pitfalls:** preparing for every imaginable change; the exercise is to reveal hidden problems, not to implement speculative features.

### Find the general rule behind special cases

- **What:** many special cases (flags, `if` chains per variant) are often instances of one general concept. Finding it replaces branching with one model and makes new variants additive.
- **How:**
  - List the known cases and ask the business for possible further ones, even unplanned ones. More cases make the abstraction visible ("simplification through apparent complication").
  - Sketch the cases (as values over time, as graphs, as tables). Look for the common shape: a function, a policy, a time-bound rule.
  - Watch for names that do not resonate with domain experts: an artificial name ("special") often hides a regular case of the general rule.
  - Generalise only within a stated context and only after several cases are known. A wrong abstraction is worse than duplication.
- **See also:** [Deep model, metamodel, policies](../modeling/09-deep-model-metamodel-policies.md).

### Find hotspots and change coupling in the history

- **What:** the repository history shows which files change most often (hotspots) and which files always change together (change coupling). Places that always change together often hide duplicated logic or a missing concept.
- **When:** before planning a refactoring in a large area, and when a keyword search found only one of two places that you suspect belong together.
- **How:**
  - Hotspots: `git log --since=1.year --format= --name-only -- src | sort | uniq -c | sort -rn | head -30`.
  - Co-changes of one file: `git log --format=%H -- <file>` and then list the other files touched by those commits; the files that appear in most of them are coupled.
  - Also look for the same ticket number in commits of different authors and for changes across modules made in one commit.
  - Weigh coupling against frequency: "always together" may mean 2 commits out of thousands. Stable code is not a priority even if it is coupled.
  - Combine with complexity trends: a class whose size jumped in one commit tells you which feature was glued onto it.
- **Pitfalls:** treating the report as a verdict; it is a signal for your own judgement and for a conversation with the people who wrote the code.
- **In this repository:** commit messages and branch names carry the issue number, so grouping commits by issue is cheap.

### Use coupling and cohesion metrics as conversation starters

- **What:** afferent coupling (who uses a class), efferent coupling (what a class uses) and lack of cohesion (disjoint clusters of fields and methods) point at classes that are risky to change and at hidden objects inside big classes.
- **How:**
  - High efferent coupling with low afferent coupling: costly to test (many stubs), small blast radius of an API change.
  - High afferent coupling on a business class "in the middle": every change cascades. Infrastructure classes and facades naturally have high values; do not judge them by business-class standards.
  - Disjoint clusters of fields and methods (by hand, or with a static analysis tool such as PHPMetrics, not installed in this repository) are candidates for a split.
  - Fields that are written but never used in any condition are there for reading: they belong to a read model, not to the decision model.
- **Pitfalls:** chasing numbers; a metric starts a conversation, it does not decide.

## Scoping the change

### Search by domain words and synonyms

- **What:** before changing a concept, find every place that implements it, including places named differently.
- **How:**
  - Search class, method, variable, comment, exception and translation names for the domain word, its synonyms, abbreviations and the words used in the UI.
  - Ask colleagues who have worked on the area longer; a concept with no class named after it is often spread across several.
  - Check every hit: the same word can mean something else in another module (a homonym), see [Language and homonyms](../modeling/14-language-and-homonyms.md).
- **In this repository:** the same concept often has a colloquial name and a model name (customer/client/party, item/SKU/product). Search for all of them, and for the routing keys and event names that carry them.

### Find usages and follow the call hierarchy

- **What:** "find usages" answers whether a symbol is used; the call hierarchy shows the flows through which a value travels, up to the observable behaviour at the end of each flow.
- **How:**
  1. Start at the symbol you want to change.
  2. Follow callers level by level and name each flow in business terms ("product publication", "contact merge").
  3. At the end of each flow you find an observable behaviour (an endpoint, a handler, a projection) that does not know the internal representation. That is where a test gives you the most room underneath.
  4. Decide per flow how far the change goes (see the next practice).
- **With Ecotone:** message-based wiring is invisible to the IDE's call hierarchy. In addition to find usages, grep for:
  - routing keys, both the constant and its literal value;
  - event names (`NAME` / `EVENT_NAME` constants and their string values) and the classes of events used as handler parameters;
  - stream names, including literals;
  - interceptor pointcuts written as `Class::method` strings. Renaming a method silently disables such an interceptor;
  - `endpointId` values, which must stay globally unique and are referenced by asynchronous channel and projection configuration.
  - Run `docker compose exec php bin/console lint:container` after changing Ecotone wiring.

### Choose cut-off points and map back

- **What:** decide where the change stops. At the cut-off point the new type is translated back to the old representation, so the rest of the system does not notice.
- **How:**
  - Typical cut-off points: DTOs and API responses, another module's gateway, persistence, presentation.
  - At the cut-off add an explicit translation (`toString()`, a mapper, a converter) and accept it as a temporary step that may look like a step back.
  - Stop where the next layer is a different module or a component nobody understands; you do not need to understand a cut-off component to change your side safely.
- **Pitfalls:** following compile errors until half the system is modified; changing a public contract (API JSON, published events) as a side effect of an internal refactoring.
- **In this repository:** a cut-off at a module boundary means the gateway in `PublishedLanguage/` keeps its signature and routing key; at the HTTP boundary the response format stays as it is unless the API change is agreed and released on its own.

### Work locally

- **What:** you cannot understand a whole legacy system. Treat the classes you change as an island: understand what your change affects, decide where to cut it off, and accept that not everything gets fixed now.
- **How:** use the observable behaviours around the island as the safety net, and the call hierarchy and greps above to find its shores.
- **In this repository:** packages are bounded contexts; stay inside one package and its published language. Reaching into another package's internals to "fix it on the way" is a separate change.

### Check hidden mutation, dynamic access and implicit contracts before deleting or retyping

- **What:** the IDE does not see every reader and writer. Before you delete a setter, change a type or rename a property, check for access it cannot see.
- **How:**
  - Getters that return mutable objects or collections: callers can mutate internal state without any setter.
  - Dynamic access: reflection, method names built from strings, framework conventions, string pointcuts.
  - Implicit serialization contracts: anything serialized and read back later, or read by another system.
  - Setter order: in legacy code one setter may depend on state set by another; moving calls can change results.
- **With Ecotone:**
  - Stored events are deserialized by converters (`Infrastructure/Converter/` in each package) and replayed by projections. Renaming a property or an event class breaks replay of existing streams. Keep the `#[NamedEvent]` name stable and let the converter read the older shape too; a change it cannot read is a new event with a new name ([module conventions](./module-conventions.md#inside-a-package)).
  - API responses are serialized; a renamed property can change the JSON returned to API clients.
  - Interceptors with `changeHeaders: true` add message headers that handlers downstream read. A header is a contract even though no class references it.
  - Public events and HTTP responses are read by other modules deployed on their own schedule (see [Context relationships and integration](../modeling/05-context-relationships-and-integration.md)); a schema change can break a reader in another module.

## Carrying out the change

### Follow the general refactoring path

- **What:** one path for every refactoring, small or large:
  1. Build safety: tests at the right level, on observable behaviours.
  2. Introduce the new concept and move the problematic logic into it, with its own tests.
  3. Connect it to the existing code.
  4. Observe the effect; correct the plan, or stop if the problem is already solved.
- **How:** write the mid-level steps down before starting (not "move field", not "refactor and deploy", but "secure the area with tests", "split the object", "teach the clients to use the new object", "migrate the data"). Writing them down reveals dependencies between steps, steps that can be done in parallel, steps that are unnecessary once the problem is solved, and the riskiest step.
- **See also:** [Testing guidelines](./testing-guidelines.md) for choosing the test level and characterization tests.

### Start from the hardest place (fail fast)

- **What:** when there are several places to start or several steps, start with the hardest or riskiest one.
- **Why:** if the plan fails, it fails early, before effort is spent on easy parts that would be wasted.
- **How:** order steps so that you could stop after any of them and keep a benefit; but if a step is mandatory and the hardest, do it first. The order depends on the problem: splitting a class for consistency and splitting it for readability may need the same steps in a different order.
- **Example:** before building a new model, prove the hardest part on real data (for example, that the new model can reproduce today's answer for an awkward case) before writing the plumbing.

### Make the change easy, then make the easy change

- **What:** first restructure so that the new requirement becomes a small, local change; then implement the requirement. The first part is usually the harder one.
- **How:** wrap a primitive in a type without changing its representation, deploy that on its own, then change the representation. The first step may already be enough.

### Add temporary bridges consciously, and remove them consciously

- **What:** transitional code (a method translating to the old type, a proxy, a forwarding controller, a second setter) lets a change go in steps. It is acceptable only if it is known to be temporary and its removal is planned.
- **How:** name the bridge after what it bridges, record when it will be removed, and remove it in its own step.

### Copy, then connect

- **What:** when moving complex logic into a new place, copy it first, make the copy work and tested, then connect it and delete the original.
- **Why:** moving and changing at the same time hides mistakes; a copy keeps the original as a reference and a fallback.
- **Pitfalls:** forgetting the original; the copy-then-delete must finish in a known step.

### Keep micro-refactorings mechanical and reversible

- **What:** prefer the IDE's automated refactorings (rename, extract method, inline, move, introduce parameter, change signature). They are safe enough that a small change does not always need a new test first.
- **How:** commit each logical step separately so it can be reverted; keep each step deployable.
- **In this repository:**
  - Run `bin/php-cs-fixer fix` and the tests of the package you changed before finishing.
  - Boundaries between packages are protected by architecture tests (see [Testing guidelines](./testing-guidelines.md#architecture-tests)).

### Teach clients the new API through a proxy before the physical split

- **What:** when splitting an object or a module, the riskiest step is moving all clients. Introduce the new object with the target API first, delegating to the old one, and move clients to it one by one. Only then move data and logic behind it.
- **Why:** you learn early whether the clients can be moved; a global change becomes a local one.
- **How:** design the new API from the analysis of how clients use the old one; the proxy has no logic; once all clients use it, the proxy becomes the real implementation step by step.
- **Pitfalls:** the proxy only works if clients speak the language of the problem. If clients walk the old structure (getters of internal nodes, parents, children), first give them an API that answers their question.
- **In this repository:** gateways in `PublishedLanguage/` are this API. Moving consumers from another module's internals to its gateway is the proxy step; changing what answers the gateway is the later, local step.

### Hide a storage split behind the existing repository or gateway

- **What:** when data moves into a new table or aggregate, keep the existing repository or gateway interface and change only its implementation.
- **Why:** "if 400 clients call this method, hide the change under it rather than rewrite 400 clients".
- **In this repository:** a gateway method keeps its routing key while its handler changes, so consumers do not notice the move.

### Decide consciously about bugs found during refactoring

- **What:** refactoring must not change observable behaviour, and fixing a bug does. A bug found on the way is a separate decision.
- **How:**
  1. Ask whether users, other modules or people outside the system have learned to live with the bug or compensate for it. Fixing it while the compensation stays creates a new bug.
  2. If unsure, ask a domain expert and postpone; if nobody noticed so far, it can wait for a separate change.
  3. If you are sure and the fix is simple, fix it in a separate commit (and, under the release rule, possibly a separate release), so it is visible and easy to revert.
- **In this repository:** differences between today's behaviour and the target model are recorded as agreed exceptions in the module's documentation and change only when readers switch.

### Keep suspicious constructs you cannot prove unused

- **What:** odd code (an exception re-wrapped in another exception, a factor that is always 1, a fallback that swallows a missing aggregate) may be relied upon somewhere you cannot see. If you cannot prove it is unused, keep it and leave the fix for a change that can prove it.

### Watch execution order changes

- **What:** moving a computation before or after a check changes when (and whether) it runs. This matters when the moved code is expensive, has side effects, or fails on data that the check used to filter out.
- **With Ecotone:**
  - Interceptors run in an order set by their precedence; `#[Before(changeHeaders: true)]` interceptors add headers before the handler runs, and moving logic between interceptor and handler changes what is available when.
  - Check whether the command bus runs in a transaction (`DbalConfiguration::withTransactionOnCommandBus()`); without it each write in a command's call graph commits on its own, so reordering writes changes which partial state is visible if a later step fails.

### Plan the data migration

- **What:** a change of storage needs a plan for existing data: when it is migrated, whether the application is available meanwhile, and what happens to data changed during the migration.
- **How:**
  - With a maintenance window: run the script during the deployment, verify, then open access.
  - Without downtime: run in the background and decide whether a change made during the copy may be lost (fine for display-only data, not for data used in decisions).
  - Incrementally: migrate, write to both places for a while, remove the old data only once the new one is trusted.
  - Projections: decide between `init` + `backfill` and `rebuild`, and the order relative to other scripts.
- **In this repository:** schema changes are new migrations (never modify existing ones); one-off data scripts are referenced from the module's release notes together with projection commands.

### Use interceptors for temporary behaviour

- **What:** an interceptor (aspect) adds behaviour around existing code without modifying it: logging calls during an investigation, comparing a new path with the old one, translating exceptions. Removing the interceptor removes the behaviour.
- **How:** define the pointcut precisely, verify it matches what you expect (a test that fails without the interceptor), and decide upfront when it will be removed.
- **With Ecotone:** `#[Around]`, `#[Before]` and `#[After]`. Prefer attribute pointcuts (a dedicated attribute on the method) over `Class::method` strings. The shadow comparison pattern is described in [Parallel models and switching](./parallel-models-and-switching.md).

### Leave the code a little better, in separate commits

- **What:** when you see a small structural problem that is cheap to remove (a long method, a magic constant, a dead branch), remove it while working nearby. Do not tolerate new "broken windows": one tolerated shortcut invites more.
- **How:** use mechanical refactorings only, and commit structural changes separately from behaviour changes, so history tells them apart and a revert of one does not revert the other.
- **Pitfalls:** turning a small clean-up into an unplanned refactoring; it must stay within the scope of the release.

### Recognise smells, then decide

- **What:** the usual groups: bloaters (long method, long parameter list, primitive obsession), object-orientation abusers (switch on type, refused bequest), change preventers (shotgun surgery, divergent change), dispensables (dead code, commented-out code), couplers (feature envy, message chains, inappropriate intimacy).
- **How:** there is no universal threshold. A long linear procedure may be fine; a shorter method of tangled business rules may not. Recognise the smell, then decide whether it hurts the change you are making. Commented-out code is deleted; the history keeps it.

### Replace nested conditionals with guard clauses

- **What:** a ladder of nested `if`s whose branches end the flow becomes a sequence of early returns or exceptions, one condition per guard.
- **How:** remove one level of nesting per step; extract complex conditions into well-named methods.

### Use Strategy or Decorator instead of flags

- **What:** a constructor or method flag that switches behaviour ("happy hours", "admin mode") multiplies with every variant. Extract an interface and express variants as implementations or decorators.
- **Example:** a decorator that turns a policy's rejection into a warning, instead of a flag inside every policy.

### Use a composite specification only for variable conditions

- **What:** when a rule varies by state, market or sales channel, express it as a tree of small conditions composed with AND/OR, built by a factory from configuration.
- **When:** only for rules that actually vary. Fixed invariants stay plain code in the model; a few fixed cases stay a plain conditional. Generalise from several cases, never from one.
- **In this repository:** market- or channel-specific rules belong in configuration evaluated by composable specifications; see [Rules and applicability](../archetypes/rules-and-applicability.md).

## Design moves

### Introduce value objects where they solve a named problem

- **What:** a small immutable type with validation in the constructor, equality by value and operations that return new instances.
- **When:** validation of the same value is repeated; the representation of a value is about to change (adding a currency, a unit, a precision) and must stay behind a stable interface; several presentations of the same value are needed; or a concept is implicit in a group of fields that always travel together.
- **How:** private constructor with named factory methods (including an explicit non-validating factory when existing data is invalid); a deliberate temporary conversion to the old primitive for not-yet-migrated clients; unit tests written first.
- **Pitfalls:** value objects everywhere (a first name that is just a string); transplanting a value object from another domain where the concept is richer; anything that needs identity, history or a lifecycle is not a value object.
- **In this repository:** value objects validate in the constructor with `Assert\Assertion` (`beberlei/assert`); `packages/common/src/Validity.php` is an example. Identifiers are typed (`PartyId`, `ProductIdentifier`), which prevents passing an identifier of one kind where another is expected.

### Replace setter sequences with business methods

- **What:** a "get, check, set" cycle in a service, or a sequence of setters that must always be called together, becomes one method on the object named after the business operation. The object decides from its own data whether the operation is allowed.
- **How:** move constructor-plus-setters into a constructor or factory; turn each get-check-set block into a method; add query methods that answer a question without exposing state ("can the driver still be proposed?"); offer "can X" and "do X" when the service needs to act on the answer; remove setters only after checking for hidden logic and dynamic access.
- **In this repository:** event-sourced aggregates follow this shape: a command handler checks rules and returns events, and an `#[EventSourcingHandler]` changes state (see `packages/party/src/Party.php`).

### Separate invariants from process rules, and decisions from consequences

- **What:** an invariant is checked immediately and blocks the change; a process rule is a consequence that can happen later and elsewhere ("if accepted, notify, award, reserve"). The decision belongs in the object that owns the data; the consequences belong in the process layer above it.
- **How:**
  - For each consequence, ask: would delaying it by seconds or minutes harm the business? If not, it is a consequence, not part of the decision.
  - Return a decision (a result type, events) from the model; let the service or event handlers carry out the consequences.
  - The decision object becomes unit-testable without stubs; the process gets its own integration test.
- **See also:** [Consistency units and rule axes](../modeling/03-consistency-units-and-rule-axes.md), [Long-running processes and messaging](../modeling/15-long-running-processes-and-messaging.md).

### Tell the kinds of logic apart

- **Validation:** needs only the input (a well-formed date range). Lives at the boundary (request DTO, value object).
- **Invariant (business rule):** needs current state and must hold immediately. Lives in the aggregate.
- **Calculation:** computes a value without changing state (a fee, a date). Lives in a pure function or policy so it can be reused, for example for a preview.
- **Process / coordination:** steps over time. Lives in a process manager, saga or event handlers.
- **In this repository:** request DTOs with validation constraints for validation, aggregates for invariants, policies (for example the `*DefiningPolicy` classes in `packages/party`) for variable rules, and sagas for processes.

### Draw boundaries by consistency and by tolerance for stale data

- **What:** an object (aggregate) contains only the data its decisions need to be consistent. Everything else is passed in as a parameter and may be stale.
- **How:** for every piece of data used in a decision, ask "how bad is it if this is stale?". If bad, it goes inside the boundary; if not, pass it in. Name the business question a condition answers ("has this already been claimed?"); often a much smaller set of data answers it.
- **Pitfalls:** locking more than needed (lower availability); leaving out data that the rule needs (lost consistency).
- **See also:** [Consistency units and rule axes](../modeling/03-consistency-units-and-rule-axes.md).

### Inject policies to separate what changes from what is stable

- **What:** when a method mixes a stable mechanism with frequently changing tuning (which items to take first, which rule applies to which client), move the choice of tuning out and pass it in as a policy.
- **Evidence:** disjoint sets of parameters, one used only for choosing and one only for executing.
- **Pitfalls:** moving the policy choice before the rule check changes execution order (see above).
- **See also:** [Deep model, metamodel, policies](../modeling/09-deep-model-metamodel-policies.md).

### Make new variants additive

- **What:** once variants sit behind a stable interface, a new variant is a new class (or a new definition), not a modification of existing ones.
- **In this repository:** new product types, feature constraints and policies are added as new classes or configuration, not coded into existing branches.

### Apply the aggregate rules

- Model true invariants inside the consistency boundary. Never broken.
- Keep aggregates small; move data not used by invariants out. May be broken knowingly.
- Reference other aggregates by identity only. Never broken.
- Change other aggregates through eventual consistency. Try not to break it; when you do, write down why.
- **See also:** [Consistency units and rule axes](../modeling/03-consistency-units-and-rule-axes.md).

### Name for intent

- **What:** a method name says what the business does, not how it is stored. If you cannot imagine a completely different implementation from the name, rename it.
- **How:** name fast, do not get attached, rename faster with the IDE; replace flag setters (`setActive(bool)`) with intention-revealing methods (`activate()`, `deactivate()`).
- **See also:** [Language and homonyms](../modeling/14-language-and-homonyms.md).

### Control time

- **What:** logic that reads "now" directly cannot be tested and is hard to refactor.
- **How:** pass the moment as a parameter or inject a clock; also find the code that causes the time-dependent state, not only the code that computes from it. A scheduler whose only job is to flip a status can often be replaced by comparing dates when the question is asked.
- **In this repository:** inject a clock (Ecotone's `EcotoneClockInterface` or `Psr\Clock\ClockInterface`); always `DateTimeImmutable`; store and exchange dates in UTC (see [timestamps](./timestamps.md)).

## Read models and CQRS

The modeling view is in [Read models, CQRS, temporal queries](../modeling/12-read-models-cqrs-temporal-queries.md); this section covers the engineering decisions.

### Choose synchronous or asynchronous feeding by the cost of stale data

- **What:** a read model fed in the same transaction is consistent but slows every write and must live in the same database; an asynchronous one can lag, needs ordering and duplicate handling, and can fall behind if processing stops.
- **How:** ask how many read models a write updates, how long the update takes, and what stale data costs the business (ask the stakeholders, not the developers). Default to the simplest option that meets that answer.
- **With Ecotone:** projections are synchronous unless marked `#[Asynchronous]`; an asynchronous projection needs a channel configured for production and an in-memory one for tests. A projection used in a decision must be synchronous with the write, or the decision must not depend on it.

### Do not use a cache as a read model

- **What:** a cache keyed by request parameters misses on the first request, after eviction and when the parameters shift; refreshing it on write brings back the original cost. A read model is built from the data it summarises and answers every request.

### Size a read model to the UI resolution and keep raw data to rebuild it

- **What:** aggregate only to the resolution the UI needs; keep the source data so the read model can be rebuilt when the resolution or logic changes.
- **With Ecotone:** event streams are the raw data; a projection can be reset and rebuilt from them.

### Backfill before go-live

- **What:** a new read model starts empty. Backfill it before anyone reads from it, or it shows partial data from the deployment date on.
- **In this repository:** list projection initialisation and backfill steps in the module's release notes, in the right order relative to data scripts.

### Treat synchronous event handlers as all-or-nothing, and check whether they are

- **What:** in-memory events handled in the same transaction look decoupled but are not: every consequence must commit only if the cause commits. A handler that sends an e-mail or calls an external system cannot be rolled back.
- **With Ecotone:** keep consequences that leave the database (e-mails, external calls, other modules' state) asynchronous and idempotent, and publish them through the [outbox](./outbox.md).

### Decouple the read model from write entities

- **What:** a read model receives primitives or event data, not the write model's entities; a DTO is a contract that does not have to be filled from one entity.
- **How:** read with SQL for reports instead of walking entities and calling getters; give DTOs a constructor from query results; find getters that exist only to feed DTOs.
- **In this repository:** projections write with DBAL `Connection`, not ORM. Read models built by reading another module's tables or streams couple to private structures; a module's read model is fed by the owners' public events.

### Pick the lowest CQRS level that solves the problem

- **Level 1:** the same storage, a different read path (dedicated SQL instead of entities).
- **Level 2:** a separate read table in the same database, fed synchronously or asynchronously.
- **Level 3:** a separate store with a different data organisation, fed asynchronously.
- CQRS does not require a command bus or command handlers: separating reads from writes is the point; the bus is one implementation.
- **In this repository:** reads go through gateways, not `QueryBus`; Ecotone handlers are the implementation, not the reason for the separation.

## Concurrency

### Diagnose before you change locking

- **Symptoms:** users or systems retry a change until it succeeds, or succeed only at quiet times; optimistic concurrency failures in the logs; one tenant or client with much larger volume.
- **How:** find the competing writes (logs around the failures, frequency of writes per record, which use cases touch the same record), then classify: write-write or write-read, and whether an invariant is at stake.
- **Checklist:** does the problem really exist or is it episodic; which locking is in place (optimistic or pessimistic, application or database); what is the atomic unit (row, stream, table); does the persistence layer write the whole state or only changes.

### Lock per data, and evict the noisy neighbour

- **What:** optimistic locking protects invariants; data without rules does not need it. When frequently changing data shares a lock with rarely changing data that has rules, move the frequently changing data out ("evict the noisy neighbour"), not the other way round.
- **How:** first check that the separated data is not bound to the rest by a rule; then choose the concurrency strategy per new unit.
- **With Ecotone:** an event-sourced aggregate is one stream and one optimistic lock. Do not let several aggregates or modules write to one stream: it widens the locking unit (see [Consistency units and rule axes](../modeling/03-consistency-units-and-rule-axes.md)).

### Use atomic SQL for counters without rules

- **What:** a counter that protects no rule can be updated with a single atomic statement (`UPDATE … SET n = n + 1`) instead of load-modify-save, which avoids lost updates and lock conflicts.
- **In this repository:** projections use idempotent upserts (`INSERT … ON CONFLICT`). A counter that does protect a rule (for example a document number sequence) is an aggregate.

### Keep multi-query views consistent where a rule binds the data

- **What:** two queries read two moments in time. For display-only data that is fine; for data bound by a strong rule (an invoice header total and its lines) both must come from one consistent read (one query, or one transaction with a suitable isolation level).

## Diagnosing performance

### Measure, and look at percentiles

- **What:** start with a measurement: which endpoint, which environment, which data (one tenant, one resource), which time of day. Look at p95 and p99, not only the average.
- **How:** keep the baseline and measure the same way after the change.

### Look for I/O first, and for N+1 patterns

- **What:** most bottlenecks in business systems are I/O. The typical pattern is a loop that triggers a query per item: an ORM getter, a gateway call or a repository load inside a loop.
- **With Ecotone:** watch for gateway or `QueryBus` calls and aggregate loads inside loops over collections (each is a message dispatch and usually a query), and for aggregates loaded only to read a value that a read model already has.
- **Pitfalls:** a small N today; local clean-ups that hide the loop; switching lazy/eager loading globally, which helps one reader and slows the others.

### Log queries while debugging

- **What:** turn on query logging and step through the slow path in a test; count queries per request before and after the change.
- **In this repository:** run the scenario as a DB-backed test with Doctrine DBAL logging or the PostgreSQL statement log to see the statements.

### Try infrastructure first

- **What:** some problems are cheaper to solve with resources (disk throughput, memory, more consumers) than with code. Compare a one-off infrastructure cost with the long-term cost of a code change.
- **With Ecotone:** asynchronous consumers can be scaled per channel; check the queue backlog in RabbitMQ before changing handler code.
