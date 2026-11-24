# Architectural drivers and deployment units

Modularisation is a tool against complexity, and boundaries also follow non-business drivers; physical separation always comes after logical separation.

## Principles

- Modularisation is a tool for fighting complexity, not a goal. It is a necessary condition of a good local architecture.
- Boundaries also follow from non-business drivers: resource intensity, pace of change, regulation, number of teams. For each driver define quality attributes; without them a decision cannot be evaluated.
- Choose the problem class and the structural element according to drivers: scaling of work, team autonomy, module autonomy, reasonable testability.
- Physical separation requires prior logical separation. A module can be deployed inside the monolith or separately; many modules can go into one unit.
- Models separated transactionally but often used together stay in one deployment unit.
- An orchestrator does not have to be a separate service; it can be a well-separated module in the monolith.
- In-process integration: transactionality, but temporal coupling and cascading failures. Distributed integration: no exactly-once, schema versioning, failure isolation.
- Local (application) architecture differs from global (deployment) architecture; each module may have a style matching its problem class.
- Questions like "module or microservice" are better postponed during modeling.

## In ArchIM

- In ArchIM every module is designed and built as a separate deployment unit: own HTTP API, own database schema, own message consumers. Modules share a monorepo (`symplify/monorepo-builder`) for development, not a runtime. See [module conventions](../engineering/module-conventions.md).
- Several modules may still run in one deployment for a small installation; this is a deployment choice that does not change the code, because modules already communicate only through HTTP and AMQP.
