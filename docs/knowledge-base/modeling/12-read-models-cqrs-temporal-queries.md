# Read models, CQRS, temporal queries

A read model is not a domain model: it is disposable, may combine many domains, and must never be the basis of a business decision.

## Principles

- A read model is not a domain model. The hardest part is discovering it and treating it separately from state-change models.
- Domain objects are not returned to the presentation layer — it breaks encapsulation and blocks refactoring.
- A command does not return domain state. Three levels of read separation (a query to the source, a view updated by the application, a separate database) give different levels of consistency; a separate database is always eventually consistent.
- A read model can always be deleted and rebuilt from the write model.
- A read model may combine data from many domains.
- A simulation ("what if") is a separate model, kept apart from the model of actual states and decisions.
- A view forced by the UI (e.g. a calendar) is often just a projection of other contexts' events.
- Data from other areas enters a decision as immutable snapshots taken at the moment of decision.
- Event sourcing makes it possible to rebuild a past state and recompute a result when logic changes.
- The simplest read model (a query to the source of truth) is an acceptable starting point, documented in an ADR.

## Anti-patterns

- A business decision taken on the basis of a read model (a poison pill).
- A split optimised for reads — it leads to consistency problems.

## In ArchIM

- Catalog search and filtering, CRM timelines and customer 360° views are read models; they may combine data from Party, Product and Catalog through their public events, but no command decides on them.
- Every module starts with the simplest read model (a query to its own source of truth) and moves to a separate projection only when a named problem requires it.
