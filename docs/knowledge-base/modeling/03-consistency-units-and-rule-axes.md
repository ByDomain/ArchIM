# Consistency units and rule axes

A consistency unit exists only where there is contention for a resource, and its size is set by the data the decision needs — nothing more.

## Principles

- Create a consistency unit only where there is resource contention.
- A consistency unit is a decision-maker's model: it allows something or it does not. Its size depends on how much data is pulled into the decision.
- Do not widen the locking unit. Lock as much as you must and nothing more. An object boundary does not have to be a locking boundary.
- Immediate consistency gives stronger guarantees and lower scalability; eventual consistency the opposite, and it requires compensation.
- Classify rules on two axes: always applicable vs. applicable only in a given use case, and immediately vs. eventually consistent. "Always" rules belong in the model, per-use-case rules in the orchestrating service, immediately consistent rules in one class.
- Changes that must be transactionally consistent belong to one context.
- Find the unit's boundary by asking the business: "what would be the consequence if this were checked later?". Rules that must be checked together, along with the events that affect them, form one consistent unit of change.
- When it is unclear whether a rule must be immediately consistent: split the models and bind them with a transaction only in the chosen use case (a process aggregate).
- In a monolith two modules may be deliberately bound by one transaction.
- Draw interactions first, boundaries second: changes requiring atomicity must be inside a boundary, and the number of arrows between boundaries should be minimal.

## Signals

- A rule checked only in some processes forces a "do not check" flag into the aggregate — a structural element (a process aggregate) is missing.
- An `if` appears that decides whether to apply the next `if` — the rule was wrongly treated as always applicable and must move outside the model.
- Many rules do not imply one consistency unit.

## Anti-patterns

- Compensation where the inconsistency window has catastrophic consequences.
- One big aggregate "just in case".

## In ArchIM

- Consistency units in ArchIM are small: one Party (its roles and registered identifiers), one product type definition version, one catalog entry, one opportunity. Cross-module rules are eventually consistent through public events.
- Uniqueness rules spanning many aggregates (one tax number per organization, one GTIN per product type) are decided per case: a dedicated small aggregate keyed by the unique value, a database constraint in the owner, or an accepted race with detection — recorded in the module's card.
- A command changes one module in one transaction; other modules learn about it asynchronously through the [outbox](../engineering/outbox.md).
