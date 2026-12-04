# Graphs

When the outcome depends more on how things are connected than on a list of steps, the model is a graph: things are vertices, and meaningful relationships are first-class edges with a name, a direction and a validity in time.

## Principles

- If the result of the system depends more on the arrangement of connections than on a list of steps, it is a graph.
- A relationship with semantics is an edge, not a foreign key; in a graph a relationship is a first-class entity with attributes, weight, direction and temporal context.
- Topology (what is possible) and policy (what is allowed) are two graphs; the result is their intersection.
- A process is a graph of states and transitions; a transition condition is a rule. A new case is one more edge.
- A "before/after" relationship leads to topological sorting; a "cannot coexist" relationship leads to colouring.
- Party forms a graph: a party is a vertex, a relationship is an edge, a capability is a property of the vertex. On that graph one detects cycles (conflicts of interest, subcontracting chains) and roles whose requirements are not met.
- A graph is introduced evolutionarily: first functions, then a library, then a graph database; the service gets a domain name.

## Signals

- Bridge words ("linked to", "follows", "replaces") and relationships of a thing to itself (a product that replaces another product, a company and its head office, a contact who represents a customer).
- Fields such as `status`, `enabled` or `isAllowed` on a relationship — a hidden second graph (the policy).

## In ArchIM

- Party is the first graph in ArchIM: parties are vertices, `PartyRelationship`s are named, directed, time-bound edges (`packages/party`). Queries such as "all subsidiaries of this head office" or "who represents this customer" are graph traversals over the relationship projection.
- Product relationships are a second graph: commercial edges (replaced by, complemented by, compatible with) and structural ones (`CONSISTS_OF` with a quantity — a multi-level bill of materials, where "explode" and "where-used" are traversals, and a cycle is forbidden by a policy). The category tree of Catalog is a third. Model them as edges with a name, direction and validity, not as foreign keys.
- Links between the graphs are typed by ownership: a product–party link (manufacturer) is an edge owned by Product attribution, a module over Product and Party; a party's ability regarding a product (service partner) is a capability owned by Party.
