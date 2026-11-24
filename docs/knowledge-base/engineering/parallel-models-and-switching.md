# Parallel models and switching

Some changes are too large for a sequence of small refactorings: the target model differs so much from the current one that the intermediate steps are not worth building. These are the team's guidelines for such changes: building a new model next to the old one, hiding both behind one abstraction, comparing their answers before switching, switching per reader or feature, and removing the old path. Small, local changes are covered in [Changing existing code](./changing-existing-code.md); how to test both models is covered in [Testing guidelines](./testing-guidelines.md).

## The house approach

ArchIM starts as a greenfield, so most modules are built directly in their target shape. The approach below applies when a model already in production is replaced by a deeper one (for example Party roles moving from values to a role-type catalogue), or when a module takes over a question answered today by a customer's existing CRM or PIM system during an onboarding.

1. **Build next to the old path.** A new model is built alongside the existing one. It does not write to the old tables or streams, does not rewire existing consumers and does not change API contracts. Until it is switched, it has no effect on users.
2. **Compare in shadow before switching.** The new model answers the same questions as the old one on production data while the old path still decides. Differences go to a divergence register and each one is classified before the switch.
3. **Switch per feature or per reader.** When the new model is ready for one question, the readers of that question are switched to it. Other questions stay on the old path. Each switch is a separate release.
4. **Behaviour stays as today.** After a switch, the behaviour visible to users is the same as before, unless a change is explicitly agreed. Agreed changes are listed as "agreed exceptions" in the module's documentation and take effect together with the switch of the reader they affect.
5. **Remove the old path in a dedicated cleanup release.** Once nothing reads or writes through the old path, it is removed in its own release, with its own data steps (for example retiring writes to a stream and keeping the stream as history).

How the release rules shape this (see [Release scope](./changing-existing-code.md#release-scope)):

- Releases are planned with the scope of one change, so "build", "switch" and "cleanup" are separate releases.
- A switch is a release that moves a reader to the new model, and going back is another release. This is why the shadow comparison happens before the switch, not after it.
- Feature flags only keep new, not yet available endpoints unreachable; they are not used to choose between an old and a new model.
- A switch release must be small enough that its effect can be verified quickly on staging and production.

## Choosing the strategy

### Greenfield in brownfield

- **What:** a local rewrite instead of a global refactoring. Locate the problematic place, name what it does (which question it answers) independently of how, design a different how, build it on the side with its own tests, compare both answers, then plug the new how into the existing what. Slimming the old entities comes afterwards.
- **When:** the current implementation is so far from the target that small steps would mostly build throwaway intermediate states.
- **Why:** the old implementation stays untouched, so going back is trivial; tests for the new code are easier to write; the team learns on a contained piece.
- **Easiest first:** parts that do not change state (queries, reports, read models) are the safest to rewrite: they can be run twice and compared without duplicated side effects. A piece with a single client is easier than one with many.

### Parallel models

- **What:** answer the same question with new code while keeping the old and new models disjoint for a while.
- **Benefits:** safety (the existing code is barely touched), freedom of design, the ability to compare, and gradual switching.
- **Costs:** features that land during the transition may need to be implemented in both models; more code to maintain; data migration if the new model has its own storage.
- **The ugly duckling phase:** for a while the system looks worse: two models, a router, comparison code. Accept it consciously as a phase with a planned end, and judge the system as a process. Do not use it as an excuse where a cheap clean solution exists.
- **Hardest part:** connecting the new model to existing clients. Plan this before the model itself.

### Strangler and branch by abstraction

- **Strangler:** build the replacement behind the same observable behaviour, route callers to it gradually at the edge of the system, and stop routing to the old implementation when it is no longer needed. It needs a point where calls can be intercepted.
- **Branch by abstraction:** inside a monolith there is no edge to intercept calls between modules. Introduce an abstraction that all callers use, with the old implementation behind it; add the new implementation behind the same abstraction; move traffic; remove the old one.
- **In this repository:** both are the same move at different levels. At the module level the abstraction is a gateway in `PublishedLanguage/` with a routing key; at the HTTP level it is the route. API clients call routes, modules call gateways.

### Separate deployment from release

- **What:** deploying the new code and making it the answer for users are two different events. Deploying it first lets it run on production infrastructure and data (in shadow) before it decides anything.
- **In this repository:** a release that builds a new model deploys it without readers; a later release switches readers. Feature flags keep new endpoints unreachable until their release; switching between old and new models is done by a release, not by a flag.

## Hiding both models

### Hide both models behind one abstraction

- **What:** clients ask one question through one interface named after the observable behaviour; behind it, a router decides which model answers. No client knows that two models exist, so removing the old one is a one-place change.
- **How:**
  1. Make sure clients speak the language of the problem. If they walk the old structure (load an aggregate and read its internals), first give them an API that answers their question and move them to it; only then can the answer be replaced.
  2. Put the old implementation behind the abstraction unchanged.
  3. Add the new implementation behind the same abstraction, hidden from the rest of the code.
  4. Put the choice in one place.
- **In this repository:**
  - A gateway method with a routing-key constant is the abstraction (`#[BusinessMethod(Gateway::KEY)]` matching `#[QueryHandler(Gateway::KEY)]`). The switch is moving the gateway's key from the old handler to the new one; consumers do not change.
  - The "router" is usually static: which handler owns the routing key in a given release. If a reader needs a transitional rule (for example "new model for tenants already migrated"), put it in one small router handler behind the gateway, not in the clients.

### Define the switching criterion

- **What:** the rule that says which model answers a given request. In general it can be per client, per country, per percentage, per time or a feature flag.
- **In this repository:** the criterion is per feature, per reader or per tenant, decided at release time. Per-percentage and runtime-toggled criteria are not used. The readiness criterion for a switch is the comparison result: no unclassified divergences for the switched question.

### Test the router

- **What:** the routing code is trivial and critical: a bug in it can make the new model decide too early, or make it impossible to go back.
- **How:** unit-test that each criterion selects the expected implementation; test the routing key wiring with a test that boots the messaging configuration and asserts which model answered; run `bin/console lint:container` after changing handlers or routing keys.

## Comparing old and new

### Move through four states

The comparison cycle has four states:

1. Old model only.
2. Old model decides; the new model runs on the same input and its answer is compared and recorded.
3. New model decides; the old model is still compared for safety.
4. New model only; the old model is removed.

In general two flags give the four states and you can jump between them at any time. In this repository each move is a release:

- state 1 → 2 is the release that builds the new model with the shadow comparison;
- state 2 → 3 (or directly 2 → 4 for readers) is the switch release;
- state 3 is used only when the old path is still fed anyway and keeping it compared costs little; going back from it means another release;
- state 4 is the cleanup release.

### Keep a divergence register and classify every difference

- **What:** the output of the comparison is a list of concrete cases where the models differ, with enough data to reproduce them (identifiers, the input, both answers, the time).
- **How:** for each divergence decide deliberately whether it is:
  - a bug in the new model: fix it;
  - a bug or quirk of the old model that users rely on: preserve it in the new model, because the behaviour stays as today;
  - a difference the business wants: record it as an agreed exception and let it take effect with the switch.
- **Pitfalls:** treating the old model's behaviour as wrong because it looks odd. Years of production use and bug reports make the old output the de facto specification ("time is the best bugfix"). A difference is a bug only when someone decides it is.
- **In this repository:** agreed exceptions are listed in the module's documentation. Report divergences in a form the team actually reads: a dedicated log channel, or a table queried during the shadow phase.

### Compare at read time

- **What:** for models that change state, do not query both models right after every write (it triples the work and the query may lack parameters). Record that the new model processed the command, and compare the two models where reads happen anyway.
- **Pitfalls:** if the models live in different storage or are fed asynchronously, the comparison must tolerate lag; compare only when both have processed the same facts (for example by event position or version).
- **In this repository:** a new model fed asynchronously from public events lags behind the old synchronous path by design; compare per identifier and version, not by wall-clock time.

### Send dual commands with exception parity

- **What:** when the new model has its own write side, the router sends each command to both models. Observable behaviour must be identical, including exceptions: catch both outcomes, compare them, and propagate what the deciding model produced, so the later switch is invisible to clients.
- **Pitfalls:**
  - In one transaction, a failure of the new (not yet live) model must not roll back the old change; in separate transactions, the two models can drift and the comparison must tolerate it.
  - The extra write costs latency; usually acceptable for the safety it gives.
  - This is expensive. Make sure the extracted model is the right one before building dual writes.
- **In this repository:** the house approach avoids dual commands where possible: new models are fed from the facts published by the owner (events, process steps), not by the old path writing twice. Where a new model must receive the same commands, the old path keeps deciding and the new model's failures are only recorded.

### Interceptor-based shadow comparison

An Ecotone `#[Around]` interceptor can run the new model next to the old one without touching the old code. Rules:

- **The old path decides.** The interceptor calls `proceed()`, keeps the old result and always returns it (or rethrows the old exception).
- **The new path cannot hurt the old one.** Its exceptions are caught and recorded as divergences; it runs read-only.
- **No writes in the main flow.** Recording a divergence must not write in the flow of the intercepted handler; write to a log or send an asynchronous command to a separate channel, so a failure to record cannot fail the user's request and nothing is committed half-way.
- **Attribute pointcut.** Target the intercepted handler with a dedicated attribute, not a `Class::method` string. Ecotone injects the attribute instance into the interceptor when it is type-hinted.
- **Removal criterion.** Write down when the interceptor goes: for example, the reader is switched and the divergence register has no unclassified entries. Remove the attribute and the interceptor in the cleanup release.
- **Tested both ways.** One test proves the interceptor fires on the target handler (it fails if the pointcut matches nothing); others prove that equal answers record nothing, different answers record a divergence, and an exception from the new model is recorded while the old result is still returned.

Sketch (not existing code):

```php
#[\Attribute(\Attribute::TARGET_METHOD)]
final class ShadowCompared
{
    /** @param class-string<ShadowComparison> $comparison */
    public function __construct(public string $comparison) {}
}

final class ShadowComparisonInterceptor
{
    #[Around(pointcut: ShadowCompared::class)]
    public function compare(
        MethodInvocation $invocation,
        ShadowCompared $shadow,
        #[Reference] ShadowComparisons $comparisons,
        #[Reference] DivergenceRegister $register,
    ): mixed {
        $oldResult = $invocation->proceed();

        try {
            $comparison = $comparisons->get($shadow->comparison);
            $newResult = $comparison->newAnswer(...$invocation->getArguments());

            if (! $comparison->equivalent($oldResult, $newResult)) {
                $register->divergence($shadow->comparison, $invocation->getArguments(), $oldResult, $newResult);
            }
        } catch (\Throwable $failure) {
            $register->failure($shadow->comparison, $invocation->getArguments(), $failure);
        }

        return $oldResult;
    }
}

// on the old handler:
#[QueryHandler(PartyGateway::ROLES_OF_PARTY)]
#[ShadowCompared(PartyRolesComparison::class)]
public function rolesOf(PartyId $partyId): array { /* unchanged */ }
```

`DivergenceRegister` logs or dispatches asynchronously; it never writes in the intercepted flow.

### String pointcuts are dangerous

- **What:** a pointcut written as `'Namespace\Class::method'` is not checked by PHPStan or by the IDE. If the class or method is renamed, moved or never existed, the interceptor silently matches nothing.
- **Rule:** for temporary interceptors such as shadow comparison, use an attribute pointcut and a test that fails when the interceptor does not fire.

### Characterization tests on a data snapshot

- **What:** when the old behaviour is not fully understood, record what it returns on realistic data and assert that the new model returns the same.
- **How:**
  - The hard part is the "given". For a model that will be replaced, a snapshot of a test environment's database (anonymised, respecting privacy rules) can serve as the given, with assertions on counts and on the answers for selected identifiers.
  - Accept it because the old code will disappear; the new model gets its own, simple tests on top.
  - Distrust a test that is green on its first run: check that it can fail.

### Comparison tests old vs new

- **What:** a test that feeds the same input to both models and asserts they agree. It is a special case: affordable when both models can run in a test and the input can be generated.
- **How:** drive both through their public entry points (the gateway or handler), not their internals; build the input through production code paths (commands, events) rather than inserting rows; cover the agreed exceptions explicitly, asserting the intended difference.

## Sequencing the change

### Extract the read model first

- **What:** if a large class exists partly to build views, introduce a read model fed by the same changes, build the views from it, and only then split the write side. The write model can then be cut without breaking screens.
- **How:** start with a parallel read path (old view and new view, compared), switch the view, then change the write side.

### Plan data: initial load, synchronisation direction, backfill

- Decide how the new model gets existing data (a one-off script, a projection backfill, replay of events) and whether a maintenance window is needed. Scripts and projection commands are listed in the module's release notes.
- Decide which model is the source of truth during the transition. At first the old one is; after the switch the direction can be reversed so the old model stays a fallback for a while.
- For a model that only answers queries, eventual consistency is usually enough; for one that also takes commands, make sure every command reaches both or that the new model is fed from the old model's facts.

### Remove the old path deliberately

- **What:** the cleanup release removes the old code, its routing keys, interceptors and comparison code, and decides what happens to its data (dropped, kept read-only as history).
- **Criterion:** no reader or writer uses the old path, the divergence register is empty or fully classified, and the switched behaviour has been accepted on production.

## Distribution and messaging

The modeling view is in [Long-running processes and messaging](../modeling/15-long-running-processes-and-messaging.md) and [Context relationships and integration](../modeling/05-context-relationships-and-integration.md).

### Outbox and inbox

- **Outbox:** a database write and a message publish cannot share a transaction; write the outgoing message to a table in the same transaction and send it afterwards.
- **Inbox:** store the incoming message and acknowledge quickly, process it in its own transaction, and deduplicate by message identifier.
- **Change data capture** is not a substitute for events: it carries row changes without the business intent behind them.
- **In this repository:** every channel that crosses a module boundary goes through the [outbox](./outbox.md), so publication is atomic with the state write; consumers deduplicate and stay idempotent.

### Sagas: orchestration or choreography

- **What:** once a process spans several modules with their own transactions, consistency becomes eventual. Orchestration puts the process state and compensations in one place that can be unit-tested and monitored; choreography lets modules react to each other's events without a central coordinator.
- **How:** prefer orchestration when the process needs ordering, compensation or monitoring, or changes often; do not let modules poll each other's databases.
- **In this repository:** long-running processes are Ecotone sagas in the module that owns the process; the Ecotone Orchestrator is an Enterprise feature and is not used until the licence is adopted.

### Watch for distributed smells inside the monolith

- **Shared persistence:** a module reads or writes another module's tables or streams; a schema change silently breaks the other side.
- **Synchronised releases:** two modules must change together in one release; a sign the boundary is wrong or the contract is not stable.
- **Inappropriate intimacy:** "get private data, process, set private data" across a boundary.
- **Wrong cut:** a feature that always touches several modules.
- **In this repository:** each module is deployed on its own, so these smells turn directly into broken deployments; see [Context relationships and integration](../modeling/05-context-relationships-and-integration.md).

### Protect contracts with contract tests

- **What:** when a consumer and a provider evolve separately, a contract owned by the provider and verified on both sides catches incompatible changes before release.
- **In this repository:** public events and HTTP APIs are the contracts between modules; each provider keeps example payloads or a schema in its package and verifies them in its tests, and consumers validate their stubs against them.
