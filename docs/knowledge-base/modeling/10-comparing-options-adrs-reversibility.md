# Comparing options, ADRs, reversibility

Decisions are made by comparing several candidate models against explicit criteria and recording the result, its assumptions and its possible evolution.

## Principles

- You can only compare when you have several models and criteria. The first model is often burdened by preference.
- Criteria for evaluating a model: correctness (a necessary condition, verified by tests), ease of use (number of translation layers, whether it can be explained to a layperson), extensibility, cost (including the cost of later change).
- Lay the options on the table and eliminate them in this order: source of truth → dependency direction → team organisation → quality attributes. Narrow a finite list of options with concrete questions.
- Record the decision in an ADR together with its assumptions (traffic, SLA) and possible next evolution steps. For equivalent options: an ADR and openness to change.
- A good technical design makes it easy to change your mind about earlier decisions — strategic and tactical.
- A deployment decision is reversible; the separation of model layers is not.
- When taking a shortcut, describe the consequences and the alternative "if there were more time".
- The designer's role is to reduce costly decisions. Some decisions are irrelevant to the model (e.g. how events are emitted behind an outbox).

## In ArchIM

- Decisions are recorded in [`docs/adr/`](../../adr/README.md) with their assumptions and the next evolution step. Decisions deliberately postponed (adoption of Ecotone Enterprise, identity provider) are listed as open there.
