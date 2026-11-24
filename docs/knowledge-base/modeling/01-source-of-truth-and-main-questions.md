# Source of truth and main questions

Every model starts from the business questions it must answer, and every important question has exactly one place that answers it authoritatively.

## Principles

- Every important business question has one source of truth. A cache is allowed for performance, but every command that affects the answer goes through the source of truth first.
- Data on screen and in a read model is stale by definition. That is harmless, because the command lands in the transactionally consistent source.
- Design the model from the main questions: list the actors and their questions, then mark the events that affect each answer.
- Questions come in three kinds: a question with a source of truth (protected by state-change rules), a "single model" question (an algorithm computed on data from many sources, where a human makes the decision), and an episodic question (an answer assembled from several models).
- A single source of truth is essential when the question is asked during a state change protected by an immediately consistent rule. Answers to episodic questions may be assembled from several modules.
- Establish the source of truth first; only then decide the direction of conformance between models.
- On the context map, write down the main questions next to each context.

## Signals

- The same events affect the answers to several questions — most likely it is one question asked by different actors, i.e. a hidden subdomain and a candidate for a single source of truth.
- Nobody can answer a question without conforming to other models — a mapping model is missing.
- A "very similar" question is not yet the same question: "which skills does a resource have" and "which of the resource's skills are available" are two questions.

## Anti-patterns

- Two models answering the same question — the most dangerous and least obvious form of model propagation; over time it leads to diverging responsibility and forces teams to synchronise.
- Moving changing logic into a second model "for convenience" — it duplicates logic and blurs the source of truth.

## In ArchIM

- Main questions per module are listed on the [context map](../target-model/README.md#context-map). Examples: Party answers "who is this party, which roles does it play, how is it related to others"; Product answers "what can be offered and what may vary in it"; Catalog answers "what is offered, to whom, in which channel and when"; CRM answers "what happened in our relationship with this party and what is the next step".
- A CRM module does not keep its own copy of customer master data as a source of truth: it delegates writes to Party and keeps snapshots or projections for reading ([crm](../target-model/contexts/crm.md)).
- "Is this product sellable in channel X today" has one owner (Catalog), even though it depends on Product definitions and validity.
