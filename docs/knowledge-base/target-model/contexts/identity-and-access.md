# Identity and access

Supporting concern: who may call a module's HTTP API, on behalf of which party, and what they may do. Archetype:
[Accounts and access](../../archetypes/accounts-and-access.md). Decisions:
[ADR 0007](../../../adr/0007-authentication-with-symfony-security.md) (authentication),
[ADR 0017](../../../adr/0017-access-module.md) (the Access module),
[ADR 0018](../../../adr/0018-one-deployment-per-customer.md) (no tenant).

## Principles

- An account is not a customer: an account references the `PartyId` it acts for, once linked (an unlinked account
  acts for nobody); a customer can exist without an account.
- Authentication settings have their own lifecycle and do not belong to the Party aggregate.
- Authorisation questions that follow from roles and relationships ("is this person an employee of that customer",
  "may this partner edit this catalog") are answered from Party data; each module takes the decision on its own
  ground.

## Authentication

- Sign-in, credentials, MFA and token issuing belong to an external OpenID Connect provider (for example Keycloak).
  ArchIM builds no login; the provider, and who operates it, is a deployment choice. Several providers may be trusted
  at once.
- Every module validates the bearer access token itself, with Symfony Security: a stateless `api` firewall, the
  `access_token` authenticator with the `oidc` handler (signature, `iss`, `aud`, `iat`, `nbf`, `exp`; keys from OIDC
  discovery, cached). One audience per module (`archim-<module>`).
- The token proves only the caller (`iss`, `sub`). The user provider shared by all `*-app` packages loads the account,
  the party it acts for and its grants from the module's projection of Access's public events; the `party_id` and
  roles claims are not read. A suspended account is denied; an account the module does not know yet is denied with
  the problem type `account-not-known`.
- Machine-to-machine access (customers' systems, Syndication's connectors) uses the client credentials grant at the
  same provider; the client is an account in Access, registered by an administrator, with its grants and, if it acts
  for an organization, its party.
- A missing or invalid token gives `401` with `WWW-Authenticate: Bearer`; a denied right gives `403`; both as
  `application/problem+json`.

## Access (`packages/access`)

- **Account**: issuer and subject, active or suspended, referencing the `PartyId` it acts for once linked; a voter
  that needs a party denies an unlinked account. Registered by an administrator or just in time through
  `GET /access/v1/me`, awaiting activation unless its issuer is configured to activate at once.
- **Provider directory**: one port for what ArchIM asks of a provider's administration API (invite or create a user,
  disable, enable, credentials reset), with one adapter per provider; Keycloak first.
- **Permissions**: each module defines its permissions and the kinds of resource they can be scoped to, and its app
  sends the catalogue to Access at every deploy. A **role** is a named set of permissions (`administrator`, `editor`,
  `viewer` shipped, others defined per deployment); a **grant** gives a role to an account everywhere or for one
  resource.
- **Published language**: public events for accounts, roles and grants, projected by every module.
- The first administrator and the machine clients needed from the start come from the configuration of `access-app`.

## Authorisation

- `access_control` requires an authenticated caller for the whole API; health endpoints are public.
- Rights are checked at the controller with `#[IsGranted(attribute, subject)]` and decided by the module's voters from
  the grants and from its own data (Party's roles and relationships, or a projection of them in another module).
  Strategy `unanimous`: a denial is never outvoted.
- A suspended account or a revoked grant takes effect in a module as soon as its public event is projected.
- Asynchronous work has no security token: who caused a change (account and party) travels in the message metadata.

## Status

| Assumption | Status |
|---|---|
| Authentication mechanism decided ([ADR 0007](../../../adr/0007-authentication-with-symfony-security.md)) | ✅ |
| Accounts, roles and grants in an Access module, any OpenID Connect provider ([ADR 0017](../../../adr/0017-access-module.md)) | ✅ decided; ⬜ [phase 9](../roadmap.md#phase-9--access), its app in [phase 11](../roadmap.md#phase-11--runtime), step 11b |
| Keycloak as the first provider: the adapter of the provider directory, Keycloak in `compose.yaml`, a test issuer of signed tokens | ⬜ [phase 10](../roadmap.md#phase-10--openid-connect-provider) |
| Firewall, user provider on Access's projections, voters and problem+json errors, Party first | ⬜ [phase 11](../roadmap.md#phase-11--runtime), step 11c |
| No tenant: one deployment per customer ([ADR 0018](../../../adr/0018-one-deployment-per-customer.md)) | ✅ |
| Actor (account, party) in message metadata of asynchronous work | ⬜ |
