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
- `PartyRelationship` is a separate aggregate (name, validity, two ends of party + role), under the
  `PartyRelationshipId` its client chooses. `PartyRelationshipDefiningPolicy` decides which may be added; Party's
  default, `RegisteredPartiesInTheirRolesPolicy`, allows one between registered parties, each holding its role, as the
  parties' read model has them in the command's transaction (`AlwaysAllowPartyRelationshipDefiningPolicy` remains for
  a deployment that relates parties it does not hold). The policy reads the read model, so it is not serialized
  against a concurrent removal of a role: a relationship can be added while one of its roles is being removed. A
  refusal is a `\DomainException`. An invalidation before the relationship started ends it at its start, so it is
  valid at no moment after its start (the end of a validity is inclusive, so it is valid at that one instant; see
  [timestamps](../../engineering/timestamps.md)).
- `Addresses` and `Capabilities` are separate aggregates per party, each guarded by a defining policy
  (`AddressDefiningPolicy`, `CapabilityDefiningPolicy`). An address is identified by the `AddressId` its client
  chooses, so a party has as many addresses of each kind as it needs; defining it again changes its details, uses or
  validity (as it is: nothing), it keeps its kind, and the default policy refuses the same details under two ids.
  `RemoveAddress` names the address by its id. A refusal is a `\DomainException`. A capability is identified by the
  `CapabilityId` its client chooses and does not change once added: added again as it is, nothing; other content under
  its id, the content of another capability of the party, or one the policy does not allow is refused. An invalidation
  before a capability started ends it at its start. Validity is always decided at a moment the caller gives (the
  command's, or a query's `validAt`), never by the wall clock.
- State roles (`Active`, `Suspended`, `Removed`) are kept as roles for now ([open questions](../../modeling/open-questions.md)).
- Streams in the PDO event store: `party` (persons and organizations), `party_relationship`, `addresses`,
  `capabilities`. Events are stored through hand-written converters (`Infrastructure/Converter/*EventConverters`,
  shapes in `StoredValues`): dates in ISO 8601 with microseconds, open validity bounds as null.
- Data that may be personal (a person's name, every party's registered identifiers and address details) is sealed in
  the stored events with a key per party; a person's personal data is erased by forgetting the key
  (crypto-shredding, [ADR 0008](../../../adr/0008-erasure-of-personal-data-by-crypto-shredding.md)).

## Read side

`ReadModel/` is Party's own read side, used by its HTTP API (other modules keep their own projections of Party's
public events). `PartyQueriesGateway` answers from three synchronous projections (`Infrastructure/ReadModel/`),
written in the command's transaction:

| Projection | Tables | Queries |
|---|---|---|
| `PartiesProjection` (stream `party`) | `party_parties`, `party_names` (every name with its validity), `party_registered_identifiers` | `party(PartyId)` → `PartyRecord`; `searchByName(SearchPartiesByName)`: part of any name valid at a moment, case-insensitive, by kind; `findByRegisteredIdentifier(FindPartiesByRegisteredIdentifier)`: exact value, by type, regardless of the identifier's validity |
| `AddressesProjection` (stream `addresses`) | `party_addresses` | `addresses(FindAddresses)`: every address, or valid at a moment, of a type, for a use; `addressesByType(FindAddressesByType)`, `addressesByUseType(FindAddressesByUseType)`, valid at a moment (now by default) |
| `RelationshipsProjection` (stream `party_relationship`) | `party_relationships` | `relationship(PartyRelationshipId)`; `relationships(FindRelationships)`: every relationship of a party (either end), or valid at a moment, with the party in a role; `relationshipsOf(FindPartyRelationships)` (either end), `relationshipsBetween(FindPartiesRelationships)` (directed), valid at a moment (now by default) |

Search results (`PartySummary`) carry the person's full name or the organization's general name valid at the searched
moment.

## Published language

- Commands (in `PublishedLanguage/Command/`): `RegisterPerson`, `RegisterCompany`, `UpdatePersonalData`,
  `DefineOrganizationName`, `InvalidateOrganizationName`, `AddRole`, `RemoveRole`, `AddRegisteredIdentifier`,
  `RemoveRegisteredIdentifier`, `AddPartyRelationship`, `InvalidatePartyRelationship`, `DefineAddress`,
  `RemoveAddress`, `AddCapability`, `InvalidateCapability`, `ErasePersonalData`.
- Gateways: `PersonGateway`, `OrganizationGateway`, `PartyRelationshipGateway`, `AddressesGateway`,
  `CapabilitiesGateway`; the read side in `ReadModel/` ([above](#read-side)).
- HTTP API `/party/v1` (`packages/party-symfony-bundle`, definition in `packages/party-contract/api/openapi.yaml`):
  `PUT /parties/{partyId}` registers a person or an organization (`kind`) under the id the client chose (`201` with
  `Location` and the party; the same registration again `200`, other data `409`, as the Distributed Bus commands, also
  comparing registered identifiers),
  `GET /parties/{partyId}`, `GET /parties?name=…` or `?registeredIdentifier=…`, `PUT`/`DELETE
  /parties/{partyId}/roles/{role}`, `POST /parties/{partyId}/registered-identifiers` and `DELETE
  …/registered-identifiers/{type}/{value}`, `PUT`/`DELETE /parties/{partyId}/personal-data` (a person only: its name
  changed, or erased with its registered identifiers), `PUT`/`DELETE /parties/{partyId}/names/{use}` (an
  organization only: its `general` or `legalForm` name set with an optional validity, or ended from now on), `GET
  /parties/{partyId}/addresses?type=&useType=&validAt=` and `PUT`/`DELETE …/addresses/{addressId}` (an address under
  the id the client chose; the same details twice or another kind under one id `422 refused`), `PUT
  /relationships/{relationshipId}` (two parties related, each in a role it holds, else `422 refused`; the same again
  `200`, other data `409`), `GET /relationships/{relationshipId}`, `GET /relationships?partyId=&role=&validAt=` and
  `DELETE /relationships/{relationshipId}` (ended from now on, kept in its history), `GET
  /parties/{partyId}/capabilities?type=&validAt=`, `GET …/capabilities/{capabilityId}`, `PUT …/{capabilityId}` (a
  capability with its operating scopes under the id the client chose; the same again `200`, other content `409`, the
  content of another capability `422 refused`) and `DELETE …/{capabilityId}` (ended from now on). Adding and taking
  away are safe to repeat, so a change the event store refuses because the party changed meanwhile is carried out
  again (up to three attempts, then `409`); a path of the other kind of party names nothing (`404`). Errors as
  `application/problem+json`.
- Authorisation of the API (ADR 0007, ADR 0017): every request carries an access token for the audience `archim-party`;
  the caller's permissions come from Access's public events (`security-symfony-bundle`). Party's catalogue
  (`PartyPermissions`, sent to Access at every deploy): `party.view` (viewer, editor, administrator), `party.register`
  (editor, administrator), `party.change` (editor, administrator), `party.personal_data` (administrator), each but
  `party.register` also grantable on one party (resource kind `party`). A route naming a party checks the permission
  on it; finding parties and registering one need it everywhere; a relationship is read or ended with the permission
  on either end and added with `party.change` on both; a person's name is read with `party.view`, and changed or
  erased only with `party.personal_data`.
- Commands from other deployments over the Distributed Bus (`PublishedLanguage/Distributed/`, JSON schemas in
  `packages/party-contract/schema/distributed/`,
  [ADR 0012](../../../adr/0012-party-accepts-commands-over-the-distributed-bus.md)):
  `party.register_person`, `party.register_organization` and `party.add_role`, received by
  `Infrastructure/Distributed/PartyCommandsReceiver`. Idempotent on the party id the sender chose: repeated with the
  same data (kind, name, every role asked for held, compared with the party as it is now, so refused after an
  erasure) they get the first outcome, with other data they are refused and the party is not changed; what Party
  cannot carry out is refused with the reason rather than retried. The outcome (`party.command_outcome`) goes to the
  command's `replyTo` from the durable `party.replies` (DBAL outbox in front of AMQP), after Party's change committed.
- Private events (event store, `Event/`): never used outside Party. Registration is one fact:
  `PersonRegistered` / `OrganizationRegistered` carry the roles and registered identifiers given at registration
  (the separate `PartyRegistered` was merged into them on 2026-11-24).
- Public events (`PublishedLanguage/PublicEvent/`, translated by `Infrastructure/PublicEvent/PartyPublicEventTranslator`):
  `public.party.person_registered`, `public.party.organization_registered`, `public.party.personal_data_updated`,
  `public.party.organization_name_changed` (defined, changed or invalidated; the name as it is now),
  `public.party.role_added`, `public.party.role_removed`, `public.party.registered_identifier_added`,
  `public.party.registered_identifier_removed`, `public.party.relationship_added`,
  `public.party.relationship_invalidated`, `public.party.address_defined`, `public.party.address_updated`,
  `public.party.address_removed`, `public.party.capability_added`, `public.party.capability_invalidated`,
  `public.party.personal_data_erased` (every consumer erases its copy of the person).
  JSON schemas with examples in `packages/party-contract/schema/public-event/` (shared definitions in
  `party.definitions.json`); `ContractTest` checks what Party publishes and runs a stand-in consumer on every example,
  and `PartyEventStoreIntegrationTest` checks the JSON the outbox forwards.
  `id` is the recording aggregate: the party for the party, addresses and capabilities streams (address and
  capability events also carry `partyId`), the relationship for relationship events; `version` is per that stream.
  Target: `public.party.parties_merged` with the merge of duplicates.
- HTTP API (target): `/party/v1/parties/{id}` (registration and reading), `/party/v1/parties/{id}/roles`,
  `/party/v1/parties/{id}/personal-data`, `/party/v1/parties/{id}/names`,
  `/party/v1/parties/{id}/addresses`, `/party/v1/parties/{id}/capabilities`, `/party/v1/relationships`, plus search
  by name and registered identifier.

## Dependencies

None on other ArchIM modules. Product identifiers appear in Party only as values of a `ProductScope` in capabilities
(service partner, installer, reseller); Party does not validate them against Product.

Consumers: CRM (registrations of persons and organizations, for the parties of interactions, and the erasure of a
person's personal data, since phase 4a), Catalog (names of the parties behind a product, from registrations, name
changes and personal data, erased with the person, since phase 3c), [Product attribution](./product-attribution.md)
(registrations of persons and organizations, to check that the party of a product–party link exists;
[ADR 0021](../../../adr/0021-product-attribution-module.md)), Identity and access.

## Status

| Assumption | Status |
|---|---|
| Person and Organization as event-sourced aggregates with roles and registered identifiers | ✅ |
| Relationships, addresses and capabilities as separate aggregates with policies | ✅ |
| Projections for read models (party, current addresses, relationships) and their queries | ✅ phase 1: synchronous `ProjectionV2`, `PartyQueriesGateway`, tested on PostgreSQL |
| Aggregate tests aligned with the current API (business time on commands and events, `Role` objects) | ✅ phase 0; aggregates are tested with the in-memory event-sourced repository |
| Converters for event-sourcing events (needed by the PDO event store) | ✅ phase 1: hand-written, every private event round-trips through JSON; all four streams stored and read back on PostgreSQL |
| Private events separated from public events in the published language | ✅ private in `Event/`, public in `PublishedLanguage/PublicEvent/`; `PublishedLanguageBoundaryTest` |
| Other packages use only Party's published language | ✅ `phparkitect.php` (other modules' library code uses no Party class, their tests only `PublishedLanguage\`); `ArchitectureTest` (subscriptions to private event names) |
| Outbox and public events over AMQP | ✅ translator and outbox (`packages/messaging`); the forwarders run in `party-app`, whose smoke test sees a public event reach the broker |
| JSON schemas of public events | ✅ phase 1, with contract tests on both sides |
| HTTP API with OpenAPI definition | 🟡 phase 11a: `/party/v1` in `party-symfony-bundle` (registering people and organizations, reading and finding parties, roles, registered identifiers, personal data, organization names, addresses, relationships, capabilities), `api/openapi.yaml` in `party-contract`, Behat scenarios; authorised since phase 11c (Party's permissions, everywhere or on one party, the `api` firewall in `party-app`) |
| Own database, migrations, deployment unit | 🟡 phase 11a: `archim_party`, Doctrine Migrations in `party-symfony-bundle`, `party-app` (kernel, FrankenPHP image, processes in `compose.yaml`); published images come with phase 11g |
| Search by name and identifier | ✅ phase 1 (`searchByName`, `findByRegisteredIdentifier`) |
| Merge of duplicate parties | ⬜ |
| Registrations and roles asked for by other deployments | ✅ phase 4c: `PartyCommandsReceiver`, `party.replies` ([ADR 0012](../../../adr/0012-party-accepts-commands-over-the-distributed-bus.md)) |
| Erasure of personal data compatible with event sourcing | ✅ phase 1: crypto-shredding ([ADR 0008](../../../adr/0008-erasure-of-personal-data-by-crypto-shredding.md)) |
| History re-published to a consumer deployed later | ✅ `PartyHistory`, `RepublishablePublicEvents` (every public event of Party), erased personal data re-published erased ([ADR 0010](../../../adr/0010-initial-state-of-a-new-consumer-of-public-events.md)) |
| Role types with requirements (`RoleRequirements`) | ⬜ |
| Capabilities scoped to products (`ProductScope`, `TemporalProductScope`) | 🟡 exist; product identifiers are plain strings, not aligned with `ProductIdentifier` |

## Changes

- 2026-12-10: the lists of an operating scope (locations, products, protocols, resources, technologies, days of the
  week) are sets: each item is held once, and the same items in another order are the same scope.
- 2026-12-10: a capability added again under its id with other content, or with the content of another capability
  of the party, and one the policy does not allow, are refused with a `\DomainException` instead of nothing recorded
  (other content under its id used to replace the capability). Invalidating a capability before it started ends it at
  its start. Nothing in the model decides validity by the wall clock any more: `Capability::satisfies()`,
  `isCurrentlyValid()` (also of `RegisteredIdentifier` and `Validity`) are gone, `Organization::getOrganizationName()`
  and `getOtherOrganizationNames()` take a moment, and `GetOrganizationName::$validAt` is required.
- 2026-12-10: a relationship is added only between registered parties holding their roles
  (`RegisteredPartiesInTheirRolesPolicy`, Party's default instead of allowing any), and a refusal of the policy is a
  `\DomainException` instead of nothing recorded. Invalidating a relationship before it started ends it at its start
  instead of recording nothing, so that ending one announced in advance takes effect: it is valid only at the instant
  it starts. The end of a validity is inclusive everywhere: an organization's name ended at a moment is still its name
  at it, also when the organization is registered again (`PUT /parties/{partyId}`).
- 2026-11-24: every invalidation (relationship, capability, organization name) distinguishes `validTo`, the business
  date until which the fact held, from `invalidatedAt`, the date of the operation. State and decisions use `validTo`;
  an invalidation can only shorten the validity and never ends it before it started. `PartyRelationshipInvalidated`
  gained `validTo`; `InvalidateOrganizationName::$invalidateAt` was renamed to `$invalidatedAt`. The redundant
  `Validity` was removed from `DefineOrganizationName`, `OrganizationNameDefined` and `OrganizationNameUpdated`: the
  validity of a name is the one inside `OrganizationName`.
- Phase 1: `RegisteredIdentifierInvalidated`, a private event no command ever recorded, was removed.

## Open points

- Found in phase 0; they do not block a stable library and are decided with the first customer's identifier rules:
  - `PassportNumber` and `TextualRegisteredIdentifier` carry a `Validity`, `Pesel` and `TaxNumber` do not.
  - Found with the demo (phase 11f): `Pesel` and `TaxNumber` check nothing of their value, so a PESEL `123` is
    registered. Planned in the roadmap (phase 13): each checks its format and the API answers `422`; what becomes of
    malformed identifiers already stored is decided then.
  - Registered identifier policies are hard-coded to `AlwaysAllowRegisteredIdentifierDefiningPolicy` in `Person` and
    `Organization`, so the check of the registered identifiers at registration never refuses anything. Decided
    (2026-12-04): it stays until further policies are added, and those policies, restrictions per role among them (as
    the archetype describes), are to be defined by the user, not only in code.
- Whether state roles stay roles or become a separate lifecycle.
- Multi-tenancy: one deployment per customer, or tenant-aware data in one deployment (Ecotone multi-tenant support
  for projections v2 is Enterprise).
