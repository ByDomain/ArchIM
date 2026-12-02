# Changing the HTTP API

Every ArchIM module exposes its own HTTP API. The API is the module's Open-Host Service for everything outside it:
user interfaces, other modules (for queries and commands), and customers' systems integrated with ArchIM. Because
modules are deployed separately, a change to an API has to keep working for clients that are not
deployed together with it.

## Where the definition lives

- Each module keeps an OpenAPI definition in its contract package (`packages/<module>-contract/api/openapi.yaml`,
  [ADR 0013](../../adr/0013-message-contracts-in-packages-of-their-own.md)). It is the contract;
  the module's functional HTTP tests validate requests and responses against it.
- Paths are versioned per module: `/<module>/v1/...`. A version is a contract for the whole lifetime of a major
  release of the module.

## Rules

- **Adding** a new endpoint, a new optional request field or a new response field is compatible and needs no new
  version. Clients must ignore unknown response fields.
- **Changing** an existing endpoint — its address, a required field, the meaning or type of a field, its status codes
  or its error format — is a breaking change. It is planned and recorded first, and released as a new version of the
  endpoint (`/v2/...`) next to the old one. The old version is deprecated (a `Deprecation` header and a note in the
  definition) and removed only in a later release, once its clients have moved.
- **Internal fields** (used by the module to decide something) are never added to a published response as a side
  effect of an internal change. The query handler returns the published shape as a dedicated read DTO; internal
  data travels next to it, in a separate typed object, so a new internal field cannot reach a response by accident.
- **Errors** use one format across modules (RFC 9457 `application/problem+json`) with a stable machine-readable `type`
  per domain error.
- **Identifiers** in the API are the module's published identifiers (`PartyId`, `ProductIdentifier`), never database
  keys.

## Exception: aligning the documentation

When a module has already been released with a specific behaviour and its OpenAPI definition describes something
else, the definition is corrected to describe what the endpoint does. This is a correction of the documentation, not
a change of the API: it needs no new endpoint version. If the documented behaviour is the intended one instead,
changing the endpoint is a regular API change and follows the rules above.
