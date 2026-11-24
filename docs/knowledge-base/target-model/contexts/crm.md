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

- Party (Customer-Supplier): CRM writes party data through Party's API and keeps a projection of Party's public events
  for display and segmentation.
- Catalog (ACL, later): an opportunity may reference offers by catalog entry identifier with a snapshot of what was
  offered.

## Status

Not started. Planned after Party reaches its first deployable release ([roadmap](../roadmap.md)). It may be split into
separate packages (interactions, consents, pipeline) if their pace of change or their buyers differ — apply the
capability test ([06](../../modeling/06-generics-mapping-models-capability-vs-product.md)).
