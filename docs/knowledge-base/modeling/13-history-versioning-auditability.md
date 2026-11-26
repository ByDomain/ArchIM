# History, versioning, auditability

History is a property of the model — explicit, immutable entries with event time and validity time — not something reconstructed from logs.

## Principles

- A correction is an explicit new entry, not an overwrite or a deletion. Reversing an operation means explicitly correcting it (a reversal with a reference).
- Event time (when it happened) differs from validity time (from when it applies).
- A version has a stable identity of the entity, immutable content, a validity period and a moment of definition. Time selects the version, not `if`s in application logic. History follows from the model, not from logs.
- To compute the past correctly you need the history of instructions, not only the history of numbers.
- Event sourcing gives full auditability, analytics and rebuilding of past state; it is a local decision for one or two models, not for the whole system.
- A snapshot is an immutable copy taken at the moment of decision.
- Policies stored and used later must be versioned.
- A public event is a contract; changing it requires versioning.

## Signals

- Constant versioning of events and APIs — a business function "smeared" across the whole system.

## Anti-patterns

- Audit tables — history of state without history of intent.
- Plan and execution in one entity; mutability.
- An audit log as the answer to business questions — it is a technical record.
- Physically deleting data that has historical meaning.

## In ArchIM

- Product type definitions are versioned: a version has a stable identity, immutable content, a validity period and a publication moment; catalog entries and orders reference a version, not "the current" definition.
- Party already keeps history through event sourcing and validity periods (`packages/common/src/Validity.php`) on roles, names, addresses and capabilities; corrections are new entries, removal is a soft state with history.
- Personal data in Party and CRM must also support erasure (right to be forgotten); the module card describes how history and erasure coexist; Party uses crypto-shredding ([ADR 0008](../../adr/0008-erasure-of-personal-data-by-crypto-shredding.md)).
