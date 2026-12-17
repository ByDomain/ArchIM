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

- **Interactions** (`Interaction`, event-sourced, stream `crm_interaction`): about exactly one party, whose timeline
  it is on, with other parties as `organizer` or `participant`; a kind (CRM's vocabulary: `call`, `meeting`, …), the
  moment it happened (UTC), a subject and notes. CRUD with history, no contention: recorded, amended (whom it is about
  never changes), retracted when recorded by mistake. Only with parties CRM knows from Party's registrations
  (`KnownParties`). The subject and the notes are personal data of the party it is about: sealed with its key and
  erased with it (ADR 0011). Data of other persons written into them is not erased with those persons: notes about a
  person belong on an interaction about that person. The timeline of a party (`CrmQueriesGateway::timeline`) lists,
  latest first, what it is about or took part in.
- **Consents** (`Consent`, event-sourced, stream `crm_consent`): one per person, purpose and channel (its id derived
  from the three), with its whole history: given, given again with other terms (they apply from their `validFrom`),
  withdrawn, given again; giving the same terms or withdrawing again changes nothing. Purposes, channels and kinds of
  sources are CRM's vocabularies; a channel, not an address, which stays in Party. Terms: a legal basis (GDPR, article
  6(1)), validity from a moment, included, and optionally until one, excluded (UTC), and a source: its kind plain, its
  detail personal data, sealed with the person's key and erased with it (ADR 0011); the consent stays provable after
  the erasure, which is not a withdrawal. Only persons CRM knows give consents. The history is never rewritten: terms
  given again start no earlier than the terms they replace and the last withdrawal (which does not work backwards,
  GDPR article 7(3)); only the first terms may start before they are recorded, for consents brought over from paper. A
  withdrawal is of a consent given; an objection to processing on legitimate interests (GDPR article 21) with nothing
  recorded before is not modelled yet. Whether communication is allowed at a moment
  (`CrmQueriesGateway::consentInForce`) and the history of a person's consents (`consentsOf`) come from the grants
  read model, each grant saying whether it ended `replaced` or `withdrawn`.
- **Opportunities** (`Opportunity`, event-sourced, stream `crm_opportunity`): what we are working towards with a party
  CRM knows, through the stages of a pipeline until won (for an actual value, not negative) or lost (for a reason;
  both CRM's vocabularies), then closed for good: closing again the same way changes nothing, anything else is
  refused, linking an interaction too, since the execution ends with the outcome. The pipeline is configured
  (`Pipeline`, `ConfiguredPipeline`): each stage has a probability of winning, copied into the opportunity when the
  stage is entered, so a later configuration does not change a forecast already made. Plan and execution are kept
  apart (the archetype): the plan (expected value, expected day of closing, an optional next step with its day) is
  revised with its whole history, the execution is the interactions with the same party linked to it and the outcome;
  an interaction is linked only while not retracted, and one retracted later drops out of the opportunity's
  interactions as it does from the timeline. Moving to the same stage or revising to the same plan changes nothing.
  The title and the description of the next step are personal data of the party: sealed with its key and erased with
  it (ADR 0011); the values and days stay, so the forecast does not change with an erasure. Queries: the pipeline of
  open opportunities (`CrmQueriesGateway::pipeline`), the forecast of those expected to close in a period, per
  currency, summed and weighted by the probability of their stages (`forecast`), and how accurate the plans were for
  those closed in a period, the first and the last plan against the outcome (`forecastAccuracy`). A won opportunity
  asks Party to give its party the role of a client (`party.add_role`, ADR 0012) and keeps Party's answer, `added` or
  `refused` with the reason, once.
- **Leads** (`Lead`, event-sourced, stream `crm_lead`): a prospect not yet a party, a person (first and last name) or
  an organization (name), with data of its own: captured, then qualified or disqualified (for a reason, CRM's
  vocabulary; qualifying again or disqualifying again for the same reason changes nothing), and a qualified lead is
  converted, always with the opportunity it opens (title, stage, plan). Converting asks Party to register the prospect
  (ADR 0012) under the party id derived from the lead's (`LeadId::partyItBecomes()`), without roles, and waits for the
  answer: once Party answers `registered`, the lead is converted, the party is known to CRM from the answer (before
  Party's public event) and the opportunity is opened under the id derived from the lead's
  (`LeadId::opportunityItOpens()`), in one transaction. Answers come at least once: a lead converted takes any later
  answer, a refusal too, as done, so the opportunity is opened once. A refusal before that leaves the lead qualified,
  with Party's reason, to be converted again. Answers carry no number of the attempt: a refusal delivered again after
  the lead was converted anew refuses that attempt too, and the lead is converted once more (Party answers a
  registration it already made `registered`). A lead may instead turn out to be a party CRM knows: it is converted at
  once, nothing goes to Party. The prospect's names are personal data sealed with the key of the party the lead
  becomes (ADR 0011): erased with that party once converted through Party, by `EraseLeadPersonalData` before (a lead
  converting or converted refuses it), and at once when converted to a known party, whose data Party holds.
  `CrmQueriesGateway::lead` and `leads` read where leads are.
- **Segments**: read models over Party and CRM data; a segment used to send a campaign is snapshotted at the moment
  of sending.

## Published language

- HTTP API, `crm-symfony-bundle` ([roadmap, phase 11d](../roadmap.md#phase-11--runtime)), defined in
  `crm-contract/api/openapi.yaml`: `/crm/v1/interactions/{interactionId}` (recorded by the first `PUT` under the UUID
  the client chooses, amended whole by every later one, whom it is about never changing; retracted by `DELETE`; after
  the erasure of the person it is about, a `PUT` carrying its former subject and notes keeps them as personal data
  given again, so a client never resends content it held from before the erasure),
  `/crm/v1/parties/{partyId}/timeline`, `/crm/v1/consents/{personId}` and
  `/crm/v1/consents/{personId}/{purpose}/{channel}` (in force at a moment; given by `PUT`, withdrawn from now by
  `DELETE`), `/crm/v1/opportunities/{opportunityId}` (opened by the first `PUT` under the UUID the client chooses,
  moved to the stage and revised to the plan of every later one, each only when it differs, whom it is with and its
  title never changing; once its person is erased, the title is no longer compared and a next step sent again is
  personal data given again), `…/won`, `…/lost` and `…/interactions/{interactionId}` (each `PUT`, the same again
  changing nothing), `/crm/v1/opportunities` (the open ones), `/crm/v1/forecast` and `/crm/v1/forecast-accuracy`,
  `/crm/v1/leads/{leadId}` (captured by the first `PUT`, its prospect never changing, nor given again once erased),
  `…/qualification`, `…/disqualification`, `…/conversion` (`POST`, not repeated: `202` while Party registers the
  party, `200` into a party CRM knows) and `…/personal-data` (`DELETE`), `/crm/v1/leads`. Permissions: `crm.view`
  reads, `crm.edit` records interactions and consents, `crm.sell` works leads and opportunities, `crm.erase` erases a
  lead's personal data. The pipeline is written in the bundle's configuration (`archim_crm.pipeline`) or is the
  application's port. Planned: `/crm/v1/segments`.
- Public events: `public.crm.interaction_recorded`, `public.crm.interaction_amended` and
  `public.crm.interaction_retracted` (kind, moment, parties and roles; never the subject or the notes), with JSON
  schemas, contract tests and re-publication (ADR 0010). `public.crm.consent_given` (purpose, channel, legal basis,
  validity, kind of source; never its detail) and `public.crm.consent_withdrawn`, likewise.
  `public.crm.opportunity_opened`, `public.crm.opportunity_moved`, `public.crm.opportunity_plan_revised`,
  `public.crm.opportunity_won` and `public.crm.opportunity_lost` (stage, probability, values as
  `{amount, currencyCode}` as in Ordering, days, outcome; never the title or the next step), likewise.
  `public.crm.lead_converted` (the party, whether Party registered it for the lead, the opportunity; never the
  prospect's data), likewise.
- Answers from Party (ADR 0012), commands to CRM's deployment over the Distributed Bus with Party's
  `party.command_outcome`: `crm.lead.party_registered` (target `leadId`) and `crm.opportunity.client_role` (target
  `opportunityId`), `PublishedLanguage\Distributed\CrmReplies`.

## Dependencies

CRM knows Party only through its public events and, once modules are deployed, its HTTP API; the library never uses
Party's classes. It keeps its own party identifier and receives Party's public events as
[module conventions](../../engineering/module-conventions.md#inside-a-package) describe.

- Party (Customer-Supplier): CRM writes party data through Party, with commands Party accepts over the Distributed Bus
  ([ADR 0012](../../../adr/0012-party-accepts-commands-over-the-distributed-bus.md)): `party.register_person` or
  `party.register_organization` when a lead is converted, `party.add_role` (`client`) when an opportunity is won.
  `Infrastructure\Distributed\PartyCommandsSender` sends them from the DBAL channel `crm.party_commands`, written in
  the transaction of the change and stored sealed as JSON, so a command leaves only after it committed; a forwarding
  channel (`OutboxConfig::forwarding()`, [outbox](../../engineering/outbox.md#guarantees)), so it waits while the
  broker is down, retried every 30 seconds, never dead-lettered; a contract test checks them against Party's schemas
  and reads every example of Party's answer. CRM keeps a projection of Party's public events (`CrmParties` on
  `crm.party_events`): the parties registered, and the erasure of a person's personal data, which forgets the person's
  key and clears the timelines, the sources of consents, the titles and next steps of opportunities and the names of
  the lead the person was (ADR 0011), once per version of the event (`erased_version`), so that a repeated erasure
  keeps data given again after it. Parties registered before CRM was deployed arrive when Party re-publishes its
  history ([ADR 0010](../../../adr/0010-initial-state-of-a-new-consumer-of-public-events.md)). Names for display and
  segmentation come with the segments.
- Catalog (ACL, later): an opportunity may reference offers by catalog entry identifier with a snapshot of what was
  offered.

## Status

Phase 4 of the [roadmap](../roadmap.md#phase-4--crm-minimal-crm), built first as a library (`packages/crm`) over
Party's public events; running it is planned with the other modules in
[runtime and deployment](../roadmap.md#phase-11--runtime). It may be split into separate packages (interactions,
consents, pipeline) if their pace of change or their buyers differ — apply the capability test
([06](../../modeling/06-generics-mapping-models-capability-vs-product.md)).

| Assumption | Status |
|---|---|
| Interaction timeline per party, parties in roles, history | ✅ phase 4a: `Interaction`, `InteractionGateway`, `CrmQueriesGateway::timeline` |
| Personal data of interactions sealed and erased with the person | ✅ phase 4a: `packages/personal-data`, `CrmParties` ([ADR 0011](../../../adr/0011-personal-data-in-crm-by-crypto-shredding.md)) |
| Parties CRM knows from Party's public events | ✅ phase 4a: `CrmParties`, consumer-side contract test on Party's schemas |
| Consents with history, legal basis, validity and a sealed source | ✅ phase 4b: `Consent`, `ConsentGateway`, `CrmQueriesGateway::consentInForce` |
| Opportunities: configured pipeline, plan with history, forecast and its accuracy | ✅ phase 4c: `Opportunity`, `OpportunityGateway`, `CrmQueriesGateway::forecast` |
| Leads converted into parties through Party's commands; won opportunities make clients | ✅ phase 4c: `Lead`, `LeadGateway`, `PartyCommandsSender` ([ADR 0012](../../../adr/0012-party-accepts-commands-over-the-distributed-bus.md)) |
| Segments | ⬜ |
| HTTP API: interactions, timelines, consents | ✅ phase 11d, part 4a: `crm-symfony-bundle` |
| HTTP API: opportunities, forecast, leads; the pipeline configured; next to Party in one kernel | ✅ phase 11d, part 4b: `crm-symfony-bundle`, `monolith-example` |
| Deployment unit | 🟡 phase 11d, part 4c: `crm-app`, its own deployment with no pipeline unless the customer writes one, smoke-tested after Access and Party; published images come with phase 11g |

## Decisions

- Personal data kept by CRM (notes of interactions, sources of consents, titles and next steps of opportunities, names
  of leads) is sealed by crypto-shredding with a key per person in CRM's own database, and erased on
  `public.party.personal_data_erased`; the facts stay readable (2026-12-01, [ADR
  0011](../../../adr/0011-personal-data-in-crm-by-crypto-shredding.md)).
- CRM writes party data with commands Party accepts over the Distributed Bus, answered to CRM's `ReplyTo`; CRM chooses
  the party id (2026-12-01, [ADR 0012](../../../adr/0012-party-accepts-commands-over-the-distributed-bus.md)).
- CRM's keys of personal data are a service of their own, `crm.personal_data_keys`, in CRM's table, never the
  `PersonalDataKeys` of the kernel: in a kernel running Party too, each module seals with its own keys and forgets them
  on its own erasure (2026-12-14, phase 11d).
- The pipeline is written in the bundle's configuration (`archim_crm.pipeline`) or is the application's port, not
  both, and empty unless one is given: a deployment without stages opens no opportunity (2026-12-14, phase 11d).
- Over HTTP, an opportunity is one resource replaced by `PUT` (its stage and plan; whom it is with and its title fixed)
  with its outcome and links as sub-resources; a lead's conversion is a `POST`, as it is not repeated; a lead's
  prospect never changes (2026-12-14, phase 11d).

## Open points

- The timeline is read further back by the moment alone (`before`): an interaction at the same moment as the last one
  of a page, beyond it, is skipped. A cursor of the moment and the interaction's id reads every one (roadmap, phase 13).
- A lead whose registration Party dead-letters (a failure other than a refusal) stays `converting`, and its
  personal data cannot be erased in CRM until an operator replays Party's dead letter; whether erasure while
  converting is allowed instead is decided with the first team using leads (ADR 0012).
- A lead keeps its prospect's name only: its contact details (e-mail, phone), and where Party keeps them for the party
  it becomes, are decided with the first team using leads.
