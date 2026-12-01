# 0008. Erasure of personal data by crypto-shredding

- Status: Accepted
- Date: 2026-11-26

## Context

Party is event-sourced ([Party](../knowledge-base/target-model/contexts/party.md)). A person's personal data is in
its events: the name (`PersonRegistered`, `PersonalDataUpdated`), the registered identifiers (PESEL, passport, other)
and the addresses (`addresses` stream). Copies of it are in Party's read models, in public events that the outbox
forwards, and in the projections that consumers in other deployments keep.

A person may ask for their personal data to be erased (right to erasure). Event streams are append-only and other
modules replay them, so the stored events cannot simply be edited. CRM will face the same question.

## Options

1. **Crypto-shredding**: personal data inside stored events is encrypted with a key per person. Erasure forgets the
   key, so every earlier event of the person becomes unreadable at once. The streams stay intact.
2. **Personal data outside events**: events carry only a reference, and the data sits in a mutable table that is
   deleted on erasure. `Person` would no longer be fully event-sourced, and every converter, projection and public
   event would have to join the table.
3. **Deleting or rewriting the streams**: the person's events are removed with SQL. This is the simplest option, but
   it bypasses the event store, breaks versions and projection positions, and loses the history of everything that
   was not personal (roles, relationships).

## Decision

Option 1, implemented in Party's hand-written event converters, with no change to the model.

- **Keys**: `PersonalDataKeys` holds one libsodium secretbox key per party. In a deployment it is
  `DbalPersonalDataKeys`, the table `party_personal_data_keys` in Party's own database, written in the command's
  transaction. Keys are never cached between calls, so a key whose transaction rolled back is never used. The table is
  created by the module's migration, never lazily in a command's transaction.
- **What is sealed** (`PersonalDataSeal`), stored as `{"sealed": "<nonce + ciphertext>"}` in place of the plain
  value: a person's name, and the registered identifiers (value and validity; the type stays readable) and address
  details of every party. The key is created with the first sealed value, whatever the order of the commands (an
  address may be defined before its party is registered). Sealing does not depend on whether the party is a person:
  an organization's identifiers and addresses are sealed too, and its key is simply never forgotten. Roles,
  relationships, capabilities, organization names and every identifier and date of the events are not personal and
  stay plain, so projections and replays keep working.
- **Erasure**: `PersonGateway::erasePersonalData(ErasePersonalData)` records `PersonalDataErased`. In the same
  transaction:
  - `Person` drops its name and identifiers;
  - `PersonalDataEraser` removes every address of the person (`EraseAddresses`, an internal command of Party sent on
    the command bus from that synchronous handler) and then forgets the key;
  - the read models delete the names, identifiers and addresses;
  - the outbox stores `public.party.personal_data_erased`.

  If anything fails, nothing is erased and the request can be repeated. Repeating it is harmless.
- **Reading after erasure**: a sealed value that cannot be opened reads as erased:
  - names are empty;
  - identifiers keep their type, with the value `erased` and an open validity;
  - address details become valid values that identify nobody (`StoredValues::erasedAddressDetails()`).

  Replaying the streams therefore still works, and the aggregates end up as after `PersonalDataErased`.
- **Consumers**: every module that keeps data from Party's public events erases its copy of the person on
  `public.party.personal_data_erased`. This is part of that event's contract.

## Consequences

- Personal data never reaches the event store in plain text, as the integration test checks on the stored payloads.
  A backup of the event store without the keys table holds no readable personal data. The keys table holds personal
  data in effect: it needs the same protection, and backups must expire on the retention schedule.
- After erasure the person is still a party, with its id, roles and relationships. New personal data (a name, an
  identifier, an address) can be given later: the first sealed value creates a new key, so it never reaches the event
  store in plain text, and the data from before the erasure stays unreadable (the integration test checks both).
- Public events forwarded before the erasure carried the person's data in plain text, as did outbox rows not yet
  forwarded. Erasure of those copies relies on consumers honouring `public.party.personal_data_erased`, and on queue
  retention.
- Writing or reading an event with sealed data costs one query on the keys table; creating a key costs an insert and
  a second read.
- Organizations' identifiers and addresses are encrypted although they are not personal data. Reading them needs the
  keys table as well; the read models and public events keep them plain.
- Changing the stored shape of sealed values needs an upcaster, like any other change of the stored events.

## Next evolution step

- CRM applies the same mechanism to its interactions and consents. Move `PersonalDataSeal` to a shared package when
  that happens. Done: `packages/personal-data` ([ADR 0011](./0011-personal-data-in-crm-by-crypto-shredding.md)).
- Key rotation, and a separate key store (for example a KMS) when a deployment requires it: `PersonalDataKeys` is the
  seam.
- In the runtime package: an HTTP endpoint for erasure requests, authorised by its own voter, and the migration of the
  keys table.
