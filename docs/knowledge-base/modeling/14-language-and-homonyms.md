# Language and homonyms

The ubiquitous language holds only inside one context; the same word in two places is a hypothesis to verify, not a proof of the same concept.

## Principles

- The ubiquitous language applies only inside a context.
- Words have different meanings in different contexts; homonyms require separate contexts.
- Linguistic analysis works both ways: homonyms separate contexts, and within a given context different things may be indistinguishable (a person and a machine as a "resource").
- Coarse-grained nouns (product, customer, price) are refined semantically in each context — this is bottom-up boundary discovery.
- Commands and events with the same name are verified by their effects; they may come from different models.
- Vocabulary is aligned with the expert.

## Signals

- The same word in two places does not mean the same thing — check the effects.
- People merge disjoint concepts only because they sound the same.
- A change in the nature of a shared concept spills over into every context that knows it.

## Anti-patterns

- Context leakage — inviting foreign concepts whose changes then cascade.
- Choreography in which process language leaks into well-distilled models.

## In ArchIM

- Homonyms to watch in ArchIM: *product* (definition in Product, offer in Catalog, instance in Inventory), *customer* (a role of a party in Party, a relationship in CRM, an account in identity), *contact* (a person in Party, a contact point such as an e-mail address, an interaction in CRM), *channel* (sales channel in Catalog, communication channel in CRM), *attribute* (a feature type in Product, presentation metadata in Catalog), *package* vs *assembly* (a package is a choice offered to the customer, an assembly is what a product consists of), *component* (a part in a `CONSISTS_OF` structure, not a software component), *service partner* (a party with a capability scoped to products, not a role of the product).
