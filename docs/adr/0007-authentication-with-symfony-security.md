# 0007. Authentication with Symfony Security and OIDC access tokens

- Status: Accepted; amended by [0017](./0017-access-module.md) and [0018](./0018-one-deployment-per-customer.md)
- Date: 2026-11-24

## Context

Every module exposes its own HTTP API and runs as its own Symfony application (`packages/<module>-app`,
[0004](./0004-deployment-unit-per-module.md)). Every API needs authentication from its first deployment. Callers are
users of the user interfaces, customers' systems and other modules. An authorisation decision depends on who the
caller is (an account), on whose behalf it acts (a party, [identity and access](../knowledge-base/target-model/contexts/identity-and-access.md))
and on its roles.

The modules are stateless HTTP APIs deployed separately: no shared session and no shared user table.

Symfony Security (8.1, the version in use) provides:

- **Firewalls** matched per request (`pattern`, `host`, `methods`, `request_matcher`; the first match wins), with
  `stateless: true`, which stores no user in the session.
- **The `access_token` authenticator**: it extracts a bearer token (`header` by default; `query_string` and
  `request_body` are discouraged by the documentation) and hands it to a `token_handler`. The built-in handlers are:
  - `oidc`: local validation of a JWT. Signature algorithms are configured explicitly. Keys come from a static
    `keyset` or from OIDC discovery, with several issuers allowed. `issuers` and `audience` are required. Encrypted
    tokens (JWE) are optional. It needs `web-token/jwt-library`.
  - `oidc_user_info`: calls the provider's userinfo endpoint on every request.
  - `oauth2`: RFC 7662 token introspection.
  - `cas`.
  - A custom service implementing `AccessTokenHandlerInterface`.
- **User providers**: any provider, including a custom one implementing `AttributesBasedUserProviderInterface`, which
  receives the user identifier and all token claims. Without a provider, the `oidc` handler creates an `OidcUser`
  whose roles default to `ROLE_USER`; OIDC defines no roles.
- **Authorisation**: `access_control`, `#[IsGranted]` on controllers (with a subject), voters (`Voter`,
  `voteOnAttribute()`, reasons via `Vote::addReason()`), the decision strategies `affirmative` (the default),
  `consensus`, `unanimous` and `priority`, and a static role hierarchy.

What the `oidc` handler checks (`OidcTokenHandler`, read in the 8.1 source):

- the signature, with the configured algorithms;
- with discovery, only keys marked for signing (`use: sig` or `key_ops`), unless `enforce_key_usage_verification: false`
  (8.1);
- the claims `iat`, `nbf`, `exp`, with no allowed clock drift, plus `aud` (equal to `audience`) and `iss` (one of
  `issuers`); `iat`, `exp`, `aud` and `iss` are mandatory;
- the identifier claim (`claim`, default `sub`): a missing one is rejected.

Any failure is a `BadCredentialsException`. The access-token authenticator answers it with
`401` and `WWW-Authenticate: Bearer …` (RFC 6750). With several discovery endpoints, a token is verified only with the
keys of its own issuer. The key set is cached in the configured pool. Its lifetime follows the provider's
`Cache-Control: max-age` or `Expires` header (1 hour when none is given, at most 30 days). A key the cache does not
know yet does not trigger a refresh.

## Options

1. **Symfony Security with the `oidc` access-token handler**: every module validates JWTs from an external OpenID
   Connect provider locally, with no call to the provider per request. The provider is a configuration choice.
2. **Symfony Security with `oauth2` introspection or `oidc_user_info`**: always current (a revoked token stops working
   at once), but one call to the provider per request and per module.
3. **An own accounts module issuing tokens**: full control, but login, password policies, MFA and key management must
   be built and secured.
4. **An API gateway authenticating in front of the modules**: modules trust a header. That is a single point of
   failure, and the modules are not safe when reached directly.

## Decision

Option 1. Authentication uses Symfony Security in every `*-app`. ArchIM does not build its own login. (Amended by
[ADR 0024](./0024-symfony-bundles-between-modules-and-runtime-packages.md): the user provider, the handlers and the
voters' base come from `archim/security-symfony-bundle`, the voters from the module's bundle; the application that
runs the bundle configures the firewall.)

- **Firewall**: one `api` firewall per module, `stateless: true`, `access_token` with the `header` extractor and the
  `oidc` token handler. Discovery is on (`discovery.base_uri` per issuer, `cache.id: cache.app`). The handler's
  settings are set per environment:
  - `algorithms`: asymmetric only, `RS256` / `ES256`;
  - `issuers`;
  - `audience`: one audience per module, for example `archim-party`.

  The identity provider is any OpenID Connect provider that issues JWT access tokens (for example Keycloak). Several
  providers are allowed at once: each one is a discovery entry and an issuer.
- **User**: an ArchIM user provider implementing `AttributesBasedUserProviderInterface` builds the user from the
  claims, with no database. Its identifier is `sub`, the account. It carries:
  - the party the caller acts for (the `party_id` claim, a Party `PartyId`);
  - the roles (a roles claim mapped to `ROLE_*`);
  - the tenant, once multi-tenancy is decided.

  The provider and the user class are shared by all `*-app` packages. Claim names are configuration, because providers
  name custom claims differently.

  (Amended by [ADR 0017](./0017-access-module.md): the token proves only the caller, `iss` and `sub`; the user provider
  loads the account, the party it acts for and its grants from the module's projection of Access's public events, and
  the `party_id` and roles claims are no longer read. [ADR 0018](./0018-one-deployment-per-customer.md): one deployment
  serves one customer, so there is no tenant.)
- **Machine-to-machine**: customers' systems and modules calling other modules use the client credentials grant at the
  same provider. The client is a `sub` with its own roles and, when it acts for an organization, a `party_id`. (Since
  [ADR 0017](./0017-access-module.md) the client is an account in Access, registered by an administrator, with its
  grants and party.)
- **Authorisation**:
  - `access_control` only requires an authenticated caller for the API (`IS_AUTHENTICATED_FULLY`). Health endpoints
    are `PUBLIC_ACCESS`.
  - Rights are checked at the controller with `#[IsGranted(attribute, subject)]`. Voters in the module answer them
    from the module's own data: Party's relationships and roles, or a projection of them in another module.
  - The decision strategy is `unanimous`, so one voter's denial is not outvoted by a role check.
- **Errors**: `401` with `WWW-Authenticate: Bearer` for a missing or invalid token, `403` for a denied right, both as
  `application/problem+json` ([HTTP API changes](../knowledge-base/engineering/http-api-changes.md)) through a
  failure handler and an access-denied handler.

## Consequences

- Validating a token costs no network call. A revoked token stays valid until it expires, so access tokens are short
  lived (minutes). Revocation that has to be immediate needs option 2 for the affected module. (Since [ADR
  0017](./0017-access-module.md) a suspended account or a revoked grant takes effect as soon as its public event is
  projected, whatever the token's lifetime.)
- Key rotation relies on the provider publishing a new key before signing with it. ArchIM caches the key set for the
  provider's announced lifetime and does not refetch on an unknown key.
- `iat`, `nbf` and `exp` are checked with no allowed drift, so module hosts keep their clocks synchronised (NTP).
- The modules depend on `symfony/security-bundle`, `web-token/jwt-library`, `symfony/http-client` and `symfony/cache`.
  The runtime image gets `ext-gmp`: the documentation warns that verification without it can be "orders of magnitude
  slower".
- Asynchronous work (outbox forwarding, consumers) runs without a Symfony security token. Who caused a change is
  carried in the message metadata (account and party), not taken from the security context.
- Tests: `KernelBrowser::loginUser()` does not work with stateless firewalls. Functional tests (Behat scenarios of
  the runtime package, [module conventions](../knowledge-base/engineering/module-conventions.md#tests)) send
  `Authorization: Bearer` with tokens signed by a test key set (a static `keyset` under `when@test`, or
  `bin/console security:oidc:generate-token`).
- The provider, and whether it is operated by ArchIM or by the customer, is a deployment decision, not a code change.

## Next evolution step

Implement the firewall, the user provider and the voters in the first runtime package, `packages/party-app`
([phase 11](../knowledge-base/target-model/roadmap.md#phase-11--runtime) of the roadmap, step 11c), with
functional tests for 401, 403 and an allowed request. The claims, the roles and the tenant are settled by [ADR
0017](./0017-access-module.md) and [ADR 0018](./0018-one-deployment-per-customer.md).
