# Party

A Party is any person or organization the system deals with, identified once and given meaning through the roles it plays, the relationships it enters, its registered identifiers and its addresses.

## Principles

- A party has exactly one technical identifier (`PartyId`); there are no separate identifiers for "person" and "company". A Party is either a Person or an Organization; a person or an organization is always the same thing, and context is given to it by roles and relationships.
- A role is neither a flag nor a type, but a property assigned to a party at a given point in time; it can be added, removed or changed. There are global roles and roles within a relationship.
- Roles can be modelled as a value, as a type hierarchy, or as a catalogue of role types.
- Registered identifiers have a type, a value and a validity period; their assignment is guarded by composable policies inside Party itself.
- Roles and identifiers are critical for operations and authorization, so changes to them must be atomic.
- A relationship (`PartyRelationship`) is a separate entity with its own identifier, a name, a validity period and `from`/`to` ends, each of which is a pair of party + role.
- An address is a separate entity with a use type and a validity period, not a field. Not everything that concerns a Party has to live in Party.
- State data (active, removed) is a different category of data than business roles.
- Party is a stateful model: it needs history, versioning, auditability and durable relationships, which is why it is an upstream service rather than a library.

## Anti-patterns

- A `User` class acting as a "suitcase" for personal data, company data, transactional data, state and roles.
- A relationship without a name, a symmetric relationship, or a relationship embedded inside the Party (Party turns into a god object).
- A literal role model (one class per kind of party).

## In ArchIM

**Status: implemented in part** in `packages/party` (namespace `ByDomain\ArchIM\Party`). Party is the foundation of the CRM side and the first module to be deployed on its own ([roadmap](../target-model/roadmap.md)).

- `Party` is an abstract event-sourced Ecotone aggregate with two kinds: `Person` (with `PersonalData`) and `Organization` (with time-bound `OrganizationName`s). Both carry roles and registered identifiers; the stream is `party`.
- Roles are values with a name (`Roles/RoleName.php`, `RoleNameRegistry.php`); state roles (`Active`, `Suspended`, `Removed`) sit next to business roles (`Client`, `HeadOffice`, `Subsidiary`). See [open questions](../modeling/open-questions.md).
- Registered identifiers have a type and validity (`TaxNumber`, `Pesel`, `PassportNumber`, `TextualRegisteredIdentifier`) and are guarded by composable `RegisteredIdentifierDefiningPolicy` implementations.
- `PartyRelationship` is a separate aggregate with a name, validity and two ends (party + role). Addresses (`EmailAddress`, `GeoAddress`, `GLNAddress`) and capabilities live in their own aggregates (`Addresses`, `Capabilities`), each with a defining policy.
- The published language (`PublishedLanguage/`) holds identifiers, commands, events and gateways (`PersonGateway`, `OrganizationGateway`, `PartyRelationshipGateway`, `AddressesGateway`, `CapabilitiesGateway`); read models are in `ReadModel/`.

Gaps and target: see [the Party card](../target-model/contexts/party.md).
