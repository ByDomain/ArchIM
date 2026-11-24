# Identity and access

Supporting concern: who may call a module's HTTP API, on behalf of which party, and what they may do. Archetype:
[Accounts and access](../../archetypes/accounts-and-access.md). Decision:
[ADR 0007](../../../adr/0007-authentication-with-symfony-security.md).

## Principles

- An account is not a customer: an account references a `PartyId`; a customer can exist without an account.
- Authentication settings have their own lifecycle and do not belong to the Party aggregate.
- Authorisation questions that follow from roles and relationships ("is this person an employee of that customer",
  "may this partner edit this catalog") are answered from Party data; each module takes the decision on its own
  ground.

## Authentication

- Accounts, login, MFA and token issuing belong to an external OpenID Connect provider (for example Keycloak). ArchIM
  builds no login; the provider, and who operates it, is a deployment choice. Several providers may be trusted at once.
- Every module validates the bearer access token itself, with Symfony Security: a stateless `api` firewall, the
  `access_token` authenticator with the `oidc` handler (signature, `iss`, `aud`, `iat`, `nbf`, `exp`; keys from OIDC
  discovery, cached). One audience per module (`archim-<module>`).
- The user is built from the token claims by a user provider shared by all `*-app` packages
  (`AttributesBasedUserProviderInterface`), with no database:
  - identifier: `sub` (the account or the client);
  - party: the `party_id` claim, the `PartyId` the caller acts for;
  - roles: a roles claim mapped to `ROLE_*`;
  - tenant: when multi-tenancy is decided.
- Machine-to-machine access (customers' systems, Syndication, a module calling another module) uses the client
  credentials grant at the same provider; the client carries its own roles and, if it acts for an organization, a
  `party_id`.
- A missing or invalid token gives `401` with `WWW-Authenticate: Bearer`; a denied right gives `403`; both as
  `application/problem+json`.

## Authorisation

- `access_control` requires an authenticated caller for the whole API; health endpoints are public.
- Rights are checked at the controller with `#[IsGranted(attribute, subject)]` and decided by the module's voters from
  its own data (Party's roles and relationships, or a projection of them in another module). Strategy `unanimous`: a
  denial is never outvoted.
- Asynchronous work has no security token: who caused a change (account and party) travels in the message metadata.

## Status

| Assumption | Status |
|---|---|
| Authentication mechanism decided ([ADR 0007](../../../adr/0007-authentication-with-symfony-security.md)) | ✅ |
| Firewall, claims-based user provider, voters and problem+json errors in the first runtime package (`packages/party-app`) | ⬜ [runtime and deployment](../roadmap.md#runtime-and-deployment) |
| Claim names (`party_id`, roles, tenant) and the role catalogue | ⬜ decide with the first provider setup and multi-tenancy |
| Actor (account, party) in message metadata of asynchronous work | ⬜ |
