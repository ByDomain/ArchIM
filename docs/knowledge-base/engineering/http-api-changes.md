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
- **Closed lists** (an `enum` of the definition) close what a request may send: another value is a malformed request
  (`400`). A list may grow without a new version, so a response field carrying its values is a plain string that
  names the list, and clients accept a value they do not know (Party's `HeldRole` next to its `Role`), unless the
  model closes the list for good, such as a party's kind (`person`, `organization`), which a response gives as its
  enum.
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
- **Moments** are answered in UTC with microseconds and the offset (`2026-12-01T10:00:00.000000+00:00`); a moment
  sent with another offset is converted to UTC ([timestamps](./timestamps.md)).

## Errors

Every error of a module's API is a problem details object (RFC 9457) with `type`, `title`, `status` and, when the
client can act on it, `detail`. The runtime bundle answers them for every route of a module's API and for every path
under its prefix that the router cannot serve (`ArchIM\RuntimeSymfonyBundle\Http`). The types every module shares:

| Status | `type` | When |
|---|---|---|
| `400` | `https://archim.bydomain/problem/malformed-request` | the request cannot be read: not a JSON object, a required field missing, a field or a query parameter of the wrong type, an unknown value of a closed list (an enum of the definition) |
| `401` | `about:blank` | no access token, or one that cannot be validated (signature, issuer, audience, expiry), with `WWW-Authenticate: Bearer` (and `error="invalid_token"` for the latter); why a token was refused is not told |
| `403` | `about:blank` | the caller may not do this, such as a token of an issuer Access does not trust, or an account without the permission; why is not told, and the caller is checked before the path, so the path tells a refused caller nothing |
| `404` | `https://archim.bydomain/problem/not-found` | the path names nothing, also when it does not hold an identifier at all |
| `409` | `https://archim.bydomain/problem/conflict` | the request is at odds with what the module already holds, such as a registration under an identifier taken by something else (`Conflict`); nothing is changed |
| `409` | `https://archim.bydomain/problem/conflict` | the resource was changed concurrently and the change was refused at every attempt (`ConcurrencyException`); nothing is changed, and the request is to be repeated |
| `422` | `https://archim.bydomain/problem/invalid-value` | a value the module does not accept (`\InvalidArgumentException` from the module, such as an assertion) |
| `422` | `https://archim.bydomain/problem/refused` | the change breaks one of the module's rules (`\DomainException`) |
| `503` | `https://archim.bydomain/problem/not-ready` | `/ready`: a dependency cannot be reached |
| other | `about:blank` | any other HTTP error, such as `405` (with `Allow`); a `500` carries no detail, and is logged |

A change the event store refuses because its aggregate changed meanwhile (another request of the same party, say) is
carried out again by the API, up to three attempts, each in a transaction of its own
(`ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange`); every change of a module's API is safe to repeat, so the next
attempt only sees what the other request did. A controller passes each change through it. Asynchronous changes are
[ADR 0025](../../adr/0025-asynchronous-changes-through-the-http-api.md), not decided yet.

A client's error (`4xx`) is not logged as an incident. A module adds its own types for its own domain errors when a
client needs to tell them apart; the `type` of a problem, once published, does not change.

## Exception: aligning the documentation

When a module has already been released with a specific behaviour and its OpenAPI definition describes something
else, the definition is corrected to describe what the endpoint does. This is a correction of the documentation, not
a change of the API: it needs no new endpoint version. If the documented behaviour is the intended one instead,
changing the endpoint is a regular API change and follows the rules above.
