# Problem classes and choice of tactics

Tactics follow from the technical class of a problem, not the other way round; the same codebase can and should use different styles for different classes.

## Principles

- After good distillation every problem has a technical class: CRUD (a note), presentation, transformation (a computation without state change), resource contention, or integration. Choose the tactic for the class, not the class for the tactic.
- The paradigm also depends on the class: concurrent state favours an object-oriented approach, data transformation favours a functional one.
- Transformations have no concurrency: input becomes output without changing state. Resource contention is a different class: data, change rules and the answer live in one model, with transactional consistency and a critical section.
- State accumulates in a few consistency cores, while the heart of the business often lies in stateless transformations.
- Shallow systems (data collectors, calculators) are a large share of all systems — tactical DDD makes no sense there.
- A lot of logic does not mean an aggregate is needed. Repeating the same problem a thousand times does not promote it to another class: many validations on local data are still CRUD with validation.
- On the context map, assign a problem class to every module.

## Signals

- The CRUD/contention boundary is settled by a test: can the data a condition relies on change while the condition is being checked (lost update, write skew)?
- The question "how do I draw the aggregate boundary" carries a hidden assumption that an aggregate is needed at all.
- Code "looks like an aggregate", but there is no concurrency, the system only suggests and a human decides — it is a transformation of facts, not an aggregate.

## Anti-patterns

- CRUD for everything first, then "hacking in" complex logic instead of matching style to problem class.
- Using aggregates for problem classes other than concurrent state change.

## In ArchIM

- Problem classes per module are listed on the [context map](../target-model/README.md#context-map). Much of a PIM is CRUD with validation and presentation (attribute values, texts, assets); contention appears only in a few places (publication of a definition version, unique identifiers such as SKU or GTIN, merging duplicate parties).
- The Ecotone aggregate is the default *form* of a state write in ArchIM even without contention; the target-model cards say which aggregates are also *consistency units* and for which rule.
- Validation of feature values against a product type (`packages/product/src/PublishedLanguage/FeatureValuesValidator.php`) is a transformation and is tested output-based.
