# 0011. Personal data in CRM by crypto-shredding

- Status: Accepted
- Date: 2026-12-01

## Context

CRM (phase 4) keeps facts about parties of its own: interactions with notes on what was said, consents with their
source (a form, a recording, a document). Notes and sources are personal data of the person concerned. A person may
ask for their personal data to be erased; Party erases its data by crypto-shredding and publishes
`public.party.personal_data_erased`, which every consumer honours for its copy
([ADR 0008](./0008-erasure-of-personal-data-by-crypto-shredding.md)).

CRM is event-sourced like Party, and the history of consents is a legal requirement: that a person consented to a
purpose through a channel, from when to when, must stay provable after the erasure, while what identifies the person
or describes them must not.

## Options

1. **Crypto-shredding in CRM, as in Party.** CRM seals the personal data inside its stored events with a key per
   person, in its own database; on `public.party.personal_data_erased` it forgets the key. The facts (purpose, channel,
   validity, legal basis, the moment of an interaction, its parties and roles) stay readable; the notes and sources do
   not.
2. **No personal data in CRM.** Interactions and consents hold identifiers only (of the party, of an address in
   Party); notes are not kept. Nothing to erase, but notes on interactions are the core of a CRM.
3. **Deleting CRM's streams of the person.** Loses the history the law requires and breaks the event store as in
   ADR 0008, option 3.

## Decision

Option 1, with the mechanism of ADR 0008 moved to a package of its own, used by Party and CRM:

- `packages/personal-data` (`ByDomain\ArchIM\PersonalData`): `PersonalDataKeys` (a key per subject, the person's party
  id as a string), `DbalPersonalDataKeys` (a keys table in the module's own database, named by the module, written in
  the command's transaction), `PersonalDataSeal` (libsodium secretbox, a sealed value stored as `{"sealed": …}`, an
  unopenable one read as erased) and `InMemoryPersonalDataKeys` for model tests.
- Party uses it with its table `party_personal_data_keys`, unchanged; its stored events and behaviour do not change.
- CRM seals the personal data of its events with its own table and forgets a person's key on
  `public.party.personal_data_erased`, received as every other public event of Party. What is personal data in each
  CRM event is decided with the event, in its card.
- Each module keeps its own keys: a module never reads another's keys table, and erasing in one module does not depend
  on the other being up.

## Consequences

- CRM's notes and consent sources never reach its event store in plain text; after the erasure a consent still proves
  what was consented to and when, without saying by whom beyond the party id.
- A person erased while CRM is down is erased when CRM consumes Party's event; until then CRM holds readable data, as
  every consumer of ADR 0008. An erasure consumed late also erases what CRM recorded about the person after the
  erasure, from data given again in Party meanwhile: more is erased than needed, never less.
- An erasure is applied once per version of Party's event: a repeated or re-published erasure must not forget the key
  of data given again after it, which Party accepts (ADR 0008).
- Free text (the subject and notes of an interaction) is sealed with the key of the party it is about. Data of other
  persons written into it (a participant named in the notes of an interaction about an organization) is not erased
  when those persons are; notes about a person belong on an interaction about that person, which the user interface
  should guide to.
- The keys table of each module holds personal data in effect and needs the protection ADR 0008 describes.
- A new package in the monorepo (composer, phparkitect, CI). It depends on no module; modules depend on it.

## Next evolution step

- Key rotation and a separate key store (a KMS) behind `PersonalDataKeys`, for every module at once.
- Sealing free text per mentioned or participating person, should the boundary above prove insufficient.
