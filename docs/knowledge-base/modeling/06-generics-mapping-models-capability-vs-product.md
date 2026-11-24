# Generics, mapping models, capability vs. product

Generic models accept data and know nothing about process steps; specific knowledge lives in process modules and in mapping models that translate between them.

## Principles

- Generic models do not know process steps. Superior process domains hold the process state and stages and take on the coupling we do not want in generics.
- A generic accepts data, not intents, and does not know the domain. The domain translates its language into the generic's language.
- A generic may change, but not by gaining concepts specific to its consumers. Test: would this concept be useful in almost any other project?
- When a new requirement cannot be closed inside a generic, a mapping model is created.
- Order of options for a new requirement: zero code (configuration) → a new model → modifying several models.
- Businesses differ mostly in how archetypal generic models are connected and mapped.
- Capability test: would someone buy this as a separate module?
- Alternative inputs and outputs of a process point to a generic subdomain; its API must be general, not based on the previous step's model.
- Variable processes (types) are specific paths over stable capabilities — not modules and not an enum. A process module per type makes sense only once process state appears.
- A generic notification accepts a pragmatic command in an OHS relationship.

## Signals

- Large changes needed in a generic — check whether a mapping model is missing.
- Missing parameters in a generic's API (e.g. preferences) — a mapping model is missing.
- A generic listens to the events of all processes — it has become a conformist and a specialised module.

## Anti-patterns

- Adding specific concepts to a generic — it turns into a specialised module and increases coupling and cognitive load.
- A generic API based on the model of the previous process step ("an order without an order").

## In ArchIM

- Party, Product, Pricing and Inventory are generics; Catalog, CRM and syndication are the specific modules that map their language onto the generics.
- A requirement such as "a B2B customer sees only the catalog of its price list" is a mapping between Party (relationship, role) and Catalog (channel, audience), not a new field in Party.
