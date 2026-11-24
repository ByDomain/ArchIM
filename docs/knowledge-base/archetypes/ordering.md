# Ordering

Ordering turns an intention into a request for fulfillment and coordinates that fulfillment — tracking its state — without performing it.

## Principles

- Ordering turns intent into a fulfillment request and orchestrates Product, Pricing, Inventory, Party and Accounting. It does not compute prices or balances itself. It is built last.
- An order coordinates but does not execute: it holds the state of fulfillment, not its mechanics. The order is a promise; fulfillment is reality.
- An order is a process aggregate and a state machine; outside the draft stage, changes are compensating processes.
- The parties to an order are pairs of party + role (party-in-role) drawn from a role vocabulary, at order level and line level (with fallback to the order level). A validation policy guards the cardinality of roles. The order keeps an immutable snapshot of each party's data.
- When a role is assigned, the order asks whether the party's Capabilities meet the role's requirements; it does not know the details of the qualification itself. Unmet requirements block confirmation.
- The price in an order is a snapshot with a breakdown. Variants: calculated, arbitrary, estimated, not yet priced; a flag says whether the price can be invoiced. The order does not choose the price list (Product does) and does not interpret the price rule (Pricing does).
- Ordering is downstream and sends commands. Fulfillment is chosen by a router based on the product type or the process (an SPI).
- With fundamentally different processes there is no single ideal Ordering.
- An order may, but does not have to, imply a reservation.

## In ArchIM

**Status: not planned for the first releases.** ArchIM starts with product information and customer relationships. Ordering becomes relevant if CRM grows quotes and orders; it would then be a downstream module built last, after Party, Product, Catalog and Pricing. See the [roadmap](../target-model/roadmap.md).
