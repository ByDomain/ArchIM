# CRM

Specific CRM module: the processes of building a relationship with customers and prospects. It records what
happened (interactions), what we may do (consents), and what we are working towards (leads and opportunities). It
delegates everything about *who* the parties are to Party: Party supports CRM processes, it does not take them over,
and CRM does not keep its own customer master data. Archetypes: [Party](../../archetypes/party.md),
[Plan and execution](../../archetypes/plan-and-execution.md), [Graphs](../../archetypes/graphs.md).

## Main questions

- What happened in our relationship with this party (calls, meetings, e-mails, notes), in order, and who took part?
- What may we communicate to this person, through which channel, on which legal basis, since when?
- Which leads and opportunities are open, at which stage, with which expected value and next step?
- How accurate was the forecast compared with what actually happened?

## Model

- **Interactions**: an append-only timeline per party; each interaction names the parties in roles (organizer,
  participant, about). CRUD with history, no contention.
- **Consents**: per person, purpose and channel, with validity and the source of the consent; withdrawal is a new
  entry. History is a legal requirement; erasure requests are honoured together with Party.
- **Leads and opportunities**: a pipeline as a state machine (a process aggregate per opportunity). Converting a
  lead registers or links a party in Party through its API (a pivotal event). Plan (expected close, forecast value,
  planned activities) and execution (actual interactions, outcome) are kept apart.
- **Segments**: read models over Party and CRM data; a segment used to send a campaign is snapshotted at the moment
  of sending.

## Published language

- HTTP API (target): `/crm/v1/interactions`, `/crm/v1/parties/{partyId}/timeline`, `/crm/v1/consents`,
  `/crm/v1/leads`, `/crm/v1/opportunities`, `/crm/v1/segments`.
- Public events (target): `public.crm.interaction_recorded`, `public.crm.consent_given`, `public.crm.consent_withdrawn`,
  `public.crm.lead_converted`, `public.crm.opportunity_won`, `public.crm.opportunity_lost`.

## Dependencies

CRM knows Party only through its public events and, once modules are deployed, its HTTP API; the library never uses
Party's classes. It keeps its own party identifier and receives Party's public events as
[module conventions](../../engineering/module-conventions.md#inside-a-package) describe (as Product does,
[ADR 0005](../../../adr/0005-product-references-parties.md#implementation)).

- Party (Customer-Supplier): CRM writes party data through Party, with commands Party accepts over the Distributed Bus
  ([ADR 0012](../../../adr/0012-party-accepts-commands-over-the-distributed-bus.md)), and keeps a projection of Party's
  public events for display and segmentation.
- Catalog (ACL, later): an opportunity may reference offers by catalog entry identifier with a snapshot of what was
  offered.

## Status

Not started. Phase 4 of the [roadmap](../roadmap.md#phase-4--crm-minimal-crm): built first as a library over Party's
public events; running it is planned with the other modules in
[runtime and deployment](../roadmap.md#runtime-and-deployment). It may be split into
separate packages (interactions, consents, pipeline) if their pace of change or their buyers differ — apply the
capability test ([06](../../modeling/06-generics-mapping-models-capability-vs-product.md)).

## Decisions

- Personal data kept by CRM (notes of interactions, sources of consents) is sealed by crypto-shredding with a key per
  person in CRM's own database, and erased on `public.party.personal_data_erased`; the facts stay readable
  (2026-12-01, [ADR 0011](../../../adr/0011-personal-data-in-crm-by-crypto-shredding.md)).
- CRM writes party data with commands Party accepts over the Distributed Bus, answered to CRM's `ReplyTo`; CRM chooses
  the party id (2026-12-01, [ADR 0012](../../../adr/0012-party-accepts-commands-over-the-distributed-bus.md)).

## Open points

- None.
