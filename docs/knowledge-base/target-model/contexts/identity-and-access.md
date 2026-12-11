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
- The token proves only the caller (`iss`, `sub`). The user provider of `security-symfony-bundle`, shared by every
  module's bundle ([ADR 0024](../../../adr/0024-symfony-bundles-between-modules-and-runtime-packages.md)), loads the
  account, the party it acts for and its grants from the kernel's projection of Access's public events; the
  `party_id` and roles claims are not read. A suspended account is denied; an account the module does not know yet
  is denied with the problem type `account-not-known`.
- Machine-to-machine access (customers' systems, Syndication's connectors) uses the client credentials grant at the
  same provider; the client is an account in Access, registered by an administrator, with its grants and, if it acts
  for an organization, its party.
- A missing or invalid token gives `401` with `WWW-Authenticate: Bearer`; a denied right gives `403`; both as
  `application/problem+json`.

## Access (`packages/access`)

- **Account** (event sourced, stream `access_account`): issuer and subject, a person or a machine client, awaiting
  activation, active or suspended, referencing the `PartyId` it acts for once linked; a voter that needs a party denies
  an unlinked account. Its id is a name-based UUID (version 5) of the issuer and the subject, so one subject never has
  two accounts. Registered:
  - by an administrator, active at once, a person or a machine client, for a party when given;
  - by invitation: the issuer's provider directory creates or finds the person by address and answers the subject,
    which Access registers, active; the address stays at the provider;
  - just in time through `GET /access/v1/me` (`RegisterOnSignIn`), awaiting activation unless its issuer is configured
    to activate at once.

  Only the subjects of trusted issuers (`TrustedIssuers`, from the app's configuration) are registered. A registration
  of a known subject with the same data, by an administrator or by invitation, activates an account awaiting
  activation since its first sign-in and otherwise changes nothing (a suspended account stays suspended); with another
  kind or party it is refused (link the party instead). A party is linked only once Access knows it from Party's
  public events (`access_known_parties`, fed on the `access.party_events` channel), as Product attribution does.
  Grants are part of the account: a role everywhere or on one resource (a kind and an id of the module that owns it),
  granted only when the role is defined. An account granting a role grants only what it holds itself: every
  permission of the role, through its own grants, everywhere or on the resource the grant is scoped to (no
  escalation), so `access.grant` alone makes nobody an administrator. A grant by the deployment itself (the first
  administrator, its machine clients) names no granting account. The shipped `administrator` grants every role only
  while the modules' catalogues name it as a default role of each of their permissions.
- **Provider directory**: one port for what ArchIM asks of a provider's administration API (invite or create a user,
  disable, enable, credentials reset), with one adapter per provider and issuer (`ProviderDirectories`), each in a
  package of its own (ADR 0023): Keycloak first (`archim/access-keycloak`: a new person gets the actions of setting a
  password and verifying the address by mail, a person who can already sign in gets no mail), an in-memory adapter
  for tests. The invitation is called before the account is registered, once its
  issuer is known to be trusted; disabling on suspension, enabling on activation and the credentials reset follow the
  committed change on the `access.provider_directory` channel. A retry keeps no order with later changes, so disabling
  and enabling follow the account's status when the call runs, not the event that asked for it. Machine clients and
  issuers without a directory are left to the provider: an invitation or a credentials reset for them is refused
  rather than accepted and never sent.
- **Permissions**: each module defines its permissions (`<module>.<action>`, `party.view`) and the kinds of resource
  they can be scoped to, and its app sends the catalogue to Access at every deploy
  (`access.replace_permission_catalogue` over the Distributed Bus, schema in `access-contract`; Access's own catalogue,
  `access.manage_accounts` and `access.grant`, through its gateway). A catalogue is ordered by the moment of its
  deploy: one no later than the catalogue held changes nothing. A permission new to the module's catalogue joins its
  default roles, which are shipped roles only; a permission no longer in it leaves every role holding it.
- **Role** (event sourced, stream `access_role`): a named set of permissions, each in a catalogue. `administrator`,
  `editor` and `viewer` are shipped: defined by the first catalogue that names them, changed by a deployment like any
  role, never removed; `administrator` keeps `access.manage_accounts` and `access.grant`, so the role that administers
  Access never loses the permissions to do it. Other roles are defined per deployment; a role some account holds is
  not removed, and a removed role may be defined again. An account defining or changing a role puts into it only
  permissions it holds itself, everywhere, and may take away any (no escalation, as for grants); the deployment itself
  names no account.
- **Published language**: public events of accounts (registered, linked to a party, activated, suspended), grants
  (granted, revoked) and roles (defined, permissions changed, removed), projected by every module; a grant names a
  role, and a role's event carries all its permissions. All of them may be re-published (ADR 0010). A requested
  credentials reset and a replaced catalogue stay private.
- **Read models**: an account with its grants (by its id, so by issuer and subject), accounts by status and party,
  the permissions an account holds through its grants, roles and catalogues (`AccessQueriesGateway`).
- The first administrator and the machine clients needed from the start come from the configuration of `access-app`:
  the step of every deploy (`archim:access:deploy`, after the migrations) replaces Access's own catalogue, and, while
  Access is not installed, registers them, active, with their roles everywhere, granted by the deployment (no granting
  account). A role no catalogue defines yet, or a party Access does not know yet, is refused: the rest is deployed, the
  step fails naming each refusal, and running it again completes the installation. Once every account of the
  configuration is registered with its roles, Access is installed (the runtime's `Installations`, [ADR
  0026](../../../adr/0026-installation-owned-by-the-runtime.md)) and the configuration is not applied again: an
  account suspended or a role revoked by an administrator stays so, and an account added to the configuration later is
  registered by an administrator. Only an installation from scratch, on an empty database, applies it anew. Without a
  first administrator in the configuration Access is not installed, as nobody could administer it afterwards.
- `access-app` takes Keycloak (`archim/access-keycloak`) as the directory of its issuer when given its server URL and
  client; the realm and public URL are those of the issuer.
- **HTTP API** (`access-symfony-bundle`, `/access/v1`, OpenAPI definition in `access-contract`): `GET /access/v1/me`
  answers the caller's account (kind, issuer, subject, status, party, grants), registering it at the first call
  (`200` either way). Its token is validated by a stateless firewall of its own path, with the `oidc` token handler
  (keys by discovery in `access-app`); its user is the token's claims, not an account, since the subject may be new.
  An issuer the firewall accepts but Access does not trust gives `403`, a missing or invalid token `401`. The issuers
  Access trusts come from the bundle's configuration (`archim_access.trusted_issuers`, values from the environment);
  `access-app` trusts one, `ACCESS_ISSUER`.
- **Administration over HTTP**: the firewall covers all of `/access/v1`. Reading accounts (`GET /accounts`, by
  status, party and page; `GET /accounts/{accountId}`), registering them (`POST /accounts`: `201`, or `200` when
  registered with the same data, `409` with other data), inviting a person (`POST /invitations`, through the issuer's
  provider directory), the party an account acts for (`PUT .../party`), its status (`PUT .../status`, `active` or
  `suspended`), a reset of its credentials (`POST .../credentials-reset`, `202`) and its grants (`PUT` and `DELETE
  .../grants/{role}` everywhere, `.../grants/{role}/{resourceKind}/{resourceId}` on one resource). Access authorises
  these itself, from its own read model, not from a projection of its events: the caller's issuer is trusted, its
  account active and holding, everywhere, `access.manage_accounts` (accounts) or `access.grant` (grants), either of
  them to read; a caller grants only what it holds itself (`422` otherwise). The caller is checked before the path, and a refusal is `403` without a reason.
- **Roles and catalogues over HTTP**: `GET /roles` and `GET /roles/{role}`, `PUT /roles/{role}` with all the role's
  permissions (`201` when it defines the role, `200` otherwise, a repeat changing nothing), `DELETE /roles/{role}`
  (a shipped or granted role stays, `422`), and `GET /catalogues`, read only: a catalogue changes with its module's
  deploy. Roles are changed with `access.manage_accounts` and read with it or `access.grant`.

## Authorisation

- `access_control` requires an authenticated caller for the whole API; health endpoints are public.
- Rights are checked at the controller with `#[IsGranted(attribute, subject)]` and decided by the module's voters from
  the grants and from its own data (Party's roles and relationships, or a projection of them in another module).
  Strategy `unanimous`: a denial is never outvoted.
- A suspended account or a revoked grant takes effect in a module as soon as its public event is projected.
- A module's permissions (`module.action`) are decided by `security-symfony-bundle`'s voter: held everywhere, or,
  with a `SecuredResource` as the subject (`party` `4b9c…`), on that resource; without a resource only a grant
  everywhere counts. A module's own voters add the rules that follow from its data.
- Each kernel keeps one projection of Access's public events for the modules it runs ([ADR
  0027](../../../adr/0027-one-projection-of-access-per-kernel.md)), in the security bundle's tables
  (`security_accounts`, `security_grants`, `security_roles`). Every fact keeps the version of the event that set it
  (an account's status and party each, every grant, every role), so events arriving out of order leave Access's
  state; a revoked grant and a removed role stay as facts holding nothing.
- A module's bundle provides its permission catalogue; `archim:security:publish-catalogues`, a step of every deploy,
  puts the catalogues of the kernel's modules in the kernel's outbox (`security.catalogues`), which forwards them to
  Access once it can be reached, so the order of the deployments does not matter.
- `PermissionVoter` decides every `module.action` whatever the subject: a subject that is neither none nor a
  `SecuredResource` is denied, so a module's own voter never decides a permission alone.
- Asynchronous work has no security token: who caused a change (account and party) travels in the message metadata.

## Status

| Assumption | Status |
|---|---|
| Authentication mechanism decided ([ADR 0007](../../../adr/0007-authentication-with-symfony-security.md)) | ✅ |
| Accounts, roles and grants in an Access module, any OpenID Connect provider ([ADR 0017](../../../adr/0017-access-module.md)) | ✅ decided; ✅ library done locally ([phase 9](../roadmap.md#phase-9--access), 2026-12-04); 🟡 its app in [phase 11](../roadmap.md#phase-11--runtime), step 11b: bundle, `GET /access/v1/me` and `access-app` done (part 1), administration of accounts done (part 2), roles and catalogues done (part 3), the first administrator, machine clients and the Keycloak directory from configuration done (part 4) |
| Keycloak as the first provider: the adapter of the provider directory, Keycloak in `compose.yaml`, a test issuer of signed tokens ([ADR 0023](../../../adr/0023-provider-adapters-in-packages-of-their-own.md)) | ✅ done locally ([phase 10](../roadmap.md#phase-10--openid-connect-provider), 2026-12-04) |
| Firewall, user provider on Access's projections, voters and problem+json errors, Party first | ✅ [phase 11](../roadmap.md#phase-11--runtime), step 11c: `security-symfony-bundle` (part 1); Party's permissions, `#[IsGranted]` on its API and the firewall in `party-app` (part 2) |
| No tenant: one deployment per customer ([ADR 0018](../../../adr/0018-one-deployment-per-customer.md)) | ✅ |
| Actor (account, party) in message metadata of asynchronous work | ⬜ |
