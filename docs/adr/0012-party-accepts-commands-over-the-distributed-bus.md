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

## Next evolution step

- More commands only as a named need of a consumer arises.
