# Deep model, metamodel, policies

A deep model is reached by generalising away special cases: it has a narrower interface and can do more, with variability pushed into policies and their selection.

## Principles

- A deep model emerges through generalisation, i.e. by removing special cases. It has a narrower interface and can do more. Special cases are pushed above the model.
- When looking for a deep model, separate what is stable from what varies.
- A metamodel has three levels of logic: stable logic, closures (policies, strategies) and the choice of closure (factories, selection rules).
- A Knowledge Level is a group of objects that defines how another group of objects should behave — it separates definition from instance.
- A hidden business assumption ("never", "always") is extracted into an injected policy (`isSatisfiedBy`); this does not violate YAGNI.
- Tuning happens in the language of the deep model (e.g. an edge weight), and a translation layer translates business language into that language.
- The client supplies the algorithm's objective function.
- A policy computed earlier, stored and used later needs versioning, because the rules may change in the meantime. Whether a policy is a parameter or a field is decided by the moment it should be computed.
- Rule configuration goes into the database as data, without scripts containing logic.

## Signals

- It is hard to say what a policy is — the problem lies in recognising what is stable and what varies.
- The stable/variable boundary reveals another model.

## In ArchIM

- The product type with features, constraints and applicability (`packages/product`) is a Knowledge Level: it defines how product instances, catalog entries and attribute values behave, so a new kind of product is new data, not new code.
- Policies in Party (`*DefiningPolicy` classes for addresses, capabilities, relationships and registered identifiers) are injected closures; the choice of policy per tenant or market is configuration.
