# Events

Events record facts in business language; private events serve one model's history, public events are contracts between models.

## Principles

- Event-sourcing events are not used for integration between models.
- Distinguish private events (internal log, event sourcing) from public ones. A public event is a contract; changing it means versioning it.
- Publishing one stable event with a computed value is better than publishing many granular internal events.
- If you know the next step of the process, use a command or a query, not an event.
- A pivotal event changes the nature of a thing, not just its status (a reservation, an offer and a sales document are different things, not three statuses in one table). Pivotal events are hard to reverse, because reversal is a separate subprocess; they mark subdomain boundaries.
- Event notification is thin; event-carried state exposes the sender's model and is suitable for caching and replication.
- Two commands may produce the same event; specific commands can be translated into one general command of the model.

## Signals

- An event has one listener and was sent only because the sender knows the next step — it is a hidden command (an oppressive event). Example: "the cocoa was spilled" instead of "clean up".
- An event paraphrases a command — either the domain is shallow (CRUD), or you need to dig with questions about behaviour: who, why, what effect, is it reversible. In a precisely cut, simple context paraphrases are normal, though.
- Technical events ("status changed", "record saved") show system language instead of business language.
- Events with nearly identical names in two models — two models of the same thing.
- A missed pivotal event shows up when looking for events that are not paraphrases of commands, and when narrating the process backwards.

## Anti-patterns

- Exposing granular internal events — it pushes computation onto the listener and amounts to sharing the internal database schema.
- An event handled in the same transaction as the sender — artificial decoupling, hidden coupling.

## In ArchIM

- Event-sourcing events of a package stay private; other modules receive separate public events from the owner's `PublishedLanguage` ([public events](../engineering/public-events.md)). Today `packages/party/src/PublishedLanguage/Events/` mixes both roles; separating them is part of the Party milestone in the [roadmap](../target-model/roadmap.md).
- Candidate pivotal events: a product type version published, a catalog entry withdrawn, a lead converted into a customer relationship, two parties merged. Each changes the nature of a thing, not only its status.
