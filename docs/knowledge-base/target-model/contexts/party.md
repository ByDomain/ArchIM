# Party

Generic upstream module: the single source of persons and organizations, their roles, relationships, registered
identifiers, addresses and capabilities. The base of the CRM side and of authorisation. Archetype:
[Party](../../archetypes/party.md).

## Main questions

- Who is this party (person or organization), and under which names and identifiers is it known?
- Which roles does it play, since when and until when?
- How is it related to other parties (employee of, represents, subsidiary of, customer of)?
- How can it be reached (e-mail, postal and geo addresses, GLN), for which use?
- What is it able or entitled to do (capabilities with operating scopes)? For example: which parties may service
  product X in region Y today, which partners may resell a product category.

## Model

- `Person` and `Organization` are event-sourced aggregates sharing the abstract `Party` (stream `party`). A party is a
  consistency unit for its roles and registered identifiers: both are checked by policies at the moment of change.
- `PartyRelationship` is a separate aggregate (name, validity, two ends of party + role).
- `Addresses` and `Capabilities` are separate aggregates per party, each guarded by a defining policy
  (`AddressDefiningPolicy`, `CapabilityDefiningPolicy`).
- State roles (`Active`, `Suspended`, `Removed`) are kept as roles for now ([open questions](../../modeling/open-questions.md)).

## Published language

- Commands (in `PublishedLanguage/Command/`): `RegisterPerson`, `RegisterCompany`, `UpdatePersonalData`,
  `DefineOrganizationName`, `InvalidateOrganizationName`, `AddRole`, `RemoveRole`, `AddRegisteredIdentifier`,
  `RemoveRegisteredIdentifier`, `AddPartyRelationship`, `InvalidatePartyRelationship`, `DefineAddress`,
  `RemoveAddress`, `AddCapability`, `InvalidateCapability`.
- Gateways: `PersonGateway`, `OrganizationGateway`, `PartyRelationshipGateway`, `AddressesGateway`,
  `CapabilitiesGateway`; queries in `ReadModel/` (`FindAddressesByType`, `FindAddressesByUseType`,
  `FindPartyRelationships`, `FindPartiesRelationships`).
- Private events (event store, `Event/`): never used outside Party. Registration is one fact:
  `PersonRegistered` / `OrganizationRegistered` carry the roles and registered identifiers given at registration
  (the separate `PartyRegistered` was merged into them on 2026-11-24).
- Public events (`PublishedLanguage/PublicEvent/`, translated by `Infrastructure/PublicEvent/PartyPublicEventTranslator`):
  `public.party.person_registered`, `public.party.organization_registered`, `public.party.personal_data_updated`,
  `public.party.organization_name_changed` (defined, changed or invalidated; the name as it is now),
  `public.party.role_added`, `public.party.role_removed`, `public.party.registered_identifier_added`,
  `public.party.registered_identifier_removed`, `public.party.relationship_added`,
  `public.party.relationship_invalidated`, `public.party.address_defined`, `public.party.address_updated`,
  `public.party.address_removed`, `public.party.capability_added`, `public.party.capability_invalidated`.
  `id` is the recording aggregate: the party for the party, addresses and capabilities streams (address and
  capability events also carry `partyId`), the relationship for relationship events; `version` is per that stream.
  Target: `public.party.parties_merged` with the merge of duplicates.
- HTTP API (target): `/party/v1/persons`, `/party/v1/organizations`, `/party/v1/parties/{id}/roles`,
  `/party/v1/parties/{id}/addresses`, `/party/v1/parties/{id}/capabilities`, `/party/v1/relationships`, plus search
  by name and registered identifier.

## Dependencies

None on other ArchIM modules. Product identifiers appear in Party only as values of a `ProductScope` in capabilities
(service partner, installer, reseller); Party does not validate them against Product.

Consumers: CRM, Catalog (manufacturers, brands, suppliers), Product (party roles for checking product–party links,
[ADR 0005](../../../adr/0005-product-references-parties.md)), Identity and access.

## Status

| Assumption | Status |
|---|---|
| Person and Organization as event-sourced aggregates with roles and registered identifiers | ✅ |
| Relationships, addresses and capabilities as separate aggregates with policies | ✅ |
| Projections for read models (party, current addresses, relationships) and their queries | ⬜ the gateway queries (`findByType`, `findByUseType`, `findByParties`, `findByParty`) were removed in phase 0 because no handler existed; query and record classes stay in `ReadModel/` |
| Aggregate tests aligned with the current API (business time on commands and events, `Role` objects) | ✅ phase 0; aggregates are tested with the in-memory event-sourced repository |
| Converters for event-sourcing events (needed by the PDO event store) | ⬜ decided 2026-11-25: hand-written, as for value objects today and as in Ordering (`OrderEventConverters`); implement in phase 1 |
| Private events separated from public events in the published language | ✅ private in `Event/`, public in `PublishedLanguage/PublicEvent/`; `PublishedLanguageBoundaryTest` |
| Outbox and public events over AMQP | 🟡 translator and outbox (`packages/messaging`) done and tested; the forwarder runs once the runtime package exists |
| JSON schemas of public events | ⬜ |
| HTTP API with OpenAPI definition | ⬜ |
| Own database, migrations, deployment unit | ⬜ |
| Search by name and identifier | ⬜ |
| Merge of duplicate parties | ⬜ |
| Erasure of personal data compatible with event sourcing | ⬜ to be decided |
| Role types with requirements (`RoleRequirements`) | ⬜ |
| Capabilities scoped to products (`ProductScope`, `TemporalProductScope`) | 🟡 exist; product identifiers are plain strings, not aligned with `ProductIdentifier` |

## Open points

- Fixed on 2026-11-24: every invalidation (relationship, capability, organization name) distinguishes `validTo`, the
  business date until which the fact held, from `invalidatedAt`, the date of the operation. State and decisions use
  `validTo`; an invalidation can only shorten the validity and never ends it before it started.
  `PartyRelationshipInvalidated` gained `validTo`; `InvalidateOrganizationName::$invalidateAt` was renamed to
  `$invalidatedAt`. The redundant `Validity` was removed from `DefineOrganizationName`, `OrganizationNameDefined` and
  `OrganizationNameUpdated`: the validity of a name is the one inside `OrganizationName`.
- Found in phase 0, to decide in phase 1:
  - `PassportNumber` and `TextualRegisteredIdentifier` carry a `Validity`, `Pesel` and `TaxNumber` do not.
  - Registered identifier policies are hard-coded to `AlwaysAllowRegisteredIdentifierDefiningPolicy` in `Person` and
    `Organization`; restrictions per role (as the archetype describes) need configuration.

- How erasure requests are honoured on event streams (crypto-shredding of personal data, or personal data kept
  outside events).
- Whether state roles stay roles or become a separate lifecycle.
- Multi-tenancy: one deployment per customer, or tenant-aware data in one deployment (Ecotone multi-tenant support
  for projections v2 is Enterprise).
