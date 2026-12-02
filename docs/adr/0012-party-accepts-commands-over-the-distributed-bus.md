# 0012. Party accepts commands over the Distributed Bus

- Status: Accepted
- Date: 2026-12-01

## Context

CRM delegates writes of party data to Party (principle 7 of the [target model](../knowledge-base/target-model/README.md)):
converting a lead registers a person or an organization, or gives an existing party the role of a client. The CRM
library may not use Party's classes (`phparkitect.php`), and Party has no HTTP API until the runtime is built
([roadmap](../knowledge-base/target-model/roadmap.md#runtime-and-deployment)). Ordering already accepts a command from
another deployment over the Distributed Bus and answers to a reply address
([ADR 0006](./0006-ordering-across-deployments.md), `ReplyTo`).

## Options

1. **Party accepts selected commands over the Distributed Bus**, in its published language: JSON with a schema, a
   receiver translating it to Party's own command, and a reply to the sender's `ReplyTo` with the outcome.
2. **The pipeline waits for Party's HTTP API.** Phase 4 stops at interactions and consents.

## Decision

Option 1, for the commands CRM needs and no more: registering a person, registering an organization, adding a role.

- Each is a JSON message with a schema in Party's published language (`party.register_person`, …), sent with
  `DistributedBus::sendCommand('party', …)`; a receiver in Party (`#[Distributed]`) maps it to Party's command.
- The sender chooses the `PartyId`, so a repeated command registers nobody twice: Party answers a registration of an
  existing id with the same outcome as the first time, when it carries the same data, and refuses it, with the reason,
  when the data differs; it never overwrites the party. Adding a role the party already has gives the same outcome as
  adding it. Both are part of the contract and of its tests.
- The outcome goes to the sender's `ReplyTo` (registered, or refused with the reason), as Ordering does, so CRM's
  process continues on the reply and never waits for a synchronous answer.
- Contract tests on both sides, as for Ordering's `ordering.update_fulfillment_state`.
- Implemented before CRM's leads and opportunities (phase 4c).

## Consequences

- CRM writes party data without a synchronous dependency on Party: a conversion waits for Party's reply, which may
  come later when Party is down.
- Party's published language grows by commands accepted from other deployments; their schemas are versioned as public
  events are.
- Once Party has an HTTP API, the same commands are also offered there; the Distributed Bus stays for processes.
- "The same data" is compared with the party as it is now: after its personal data was erased (ADR 0008) or a role
  given at registration removed, a repeated registration is refused, and the party is still not changed. A sender
  treats such a refusal after an earlier `registered` as a registration done, not as an error.
- A command that ends in Party's dead letter (a failure other than a refusal) is not answered until an operator
  replays it: the sender's process waits, and a CRM lead stays `converting`, its personal data not erasable in CRM
  meanwhile.
- A command that ends in Party's dead letter keeps the personal data it carries (a person's name) in plain text,
  outside crypto-shredding: the dead letter is cleared of a person's commands when the person is erased, or kept only
  for a short time. Outcomes carry no personal data.

## Implementation

- `PublishedLanguage/Distributed/PartyCommands` (names, service `party`), `PartyCommandOutcome` and the schemas
  `party.register_person`, `party.register_organization`, `party.add_role` and `party.command_outcome`, in
  `packages/party-contract/schema/distributed/` since [ADR 0013](./0013-message-contracts-in-packages-of-their-own.md).
- `Infrastructure/Distributed/PartyCommandsReceiver` checks Party's read model, kept in the command's transaction, for
  a party already registered, so that a repeated command never reaches the event store; two copies delivered at once
  make one fail there and be retried. An organization is registered under its general name. Moments are converted to
  UTC where they enter Party. Refusals (`PartyCommandRefused`) are decided before Party's gateways are called; any
  other exception is retried, since a failed statement leaves the transaction aborted.
- The outcome is written to `party.replies`, an AMQP channel behind a DBAL outbox (`OutboxConfig::durable()`, as
  Ordering's replies), in the command's transaction, and sent with `ReplySender`; it waits in the outbox while the
  broker is down. An empty `context` is left out of it.
- `role` and `dateTime` are copied into the commands' definitions, since a schema's `$ref` resolves within its
  directory; a contract test keeps them equal to those of the public events.
- Contract tests of the schemas (`DistributedCommandsContractTest`) and `PartyCommandsIntegrationTest` on PostgreSQL.
- The sender's side, CRM (phase 4c): `Infrastructure\Distributed\PartyCommandsSender` sends the registration of a
  converted lead's prospect and `party.add_role` (`client`) for a won opportunity from the DBAL channel
  `crm.party_commands`, a forwarding channel (`OutboxConfig::forwarding()`: retried every 30 seconds while the broker
  is down, never dead-lettered), written in the transaction of the change and stored sealed as JSON
  (`PartyCommandsChannelConverter`); the answers arrive at `crm.lead.party_registered` and
  `crm.opportunity.client_role` (`CrmReplies`), taken once by the lead and the opportunity, so an answer delivered
  again changes nothing. The party id is derived from the lead's, so a conversion meets the same party.
  `PartyCommandsContractTest` checks CRM's commands against Party's schemas and reads every example of the answer;
  `LeadsIntegrationTest` runs the whole conversion on PostgreSQL.

## Next evolution step

- More commands only as a named need of a consumer arises.
