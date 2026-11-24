# Plan and execution

A plan states what is intended and an execution records what actually happened; they are separate things, and the difference between them is worth modelling as an object of its own.

## Principles

- Plan and execution are separate entities, and the difference between them (the delta) is a first-class object.
- The delta works on numbers, schedules and graphs, with injected policies for interpretation and tolerance.
- Separating plan from execution at a pivotal event makes it possible to compute the difference and evaluate the quality of planning.
- "What if" simulations require immutability (a functional core with a mutable shell).
- The delta can be a contract published by a module (Open-Host Service).

## Anti-patterns

- A plan computed from execution data.
- Plan and execution in one entity.
- Audit tables instead of a history of intentions.
- Mutability.

## In ArchIM

**Status: candidate for CRM.** A sales pipeline has a plan (forecast, expected close date, planned activities) and an execution (actual interactions, won or lost). Keeping them separate makes forecast accuracy measurable. See [CRM](../target-model/contexts/crm.md).
