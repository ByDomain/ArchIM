# 0017. Access: accounts and permissions, with any OpenID Connect provider

- Status: Accepted
- Date: 2026-12-03

## Context

[ADR 0007](./0007-authentication-with-symfony-security.md) leaves sign-in, passwords, MFA and token issuing to an
external OpenID Connect provider and validates access tokens in every module. It takes the party a caller acts for and
its roles from token claims (`party_id`, a roles claim), with no database. Three needs are not covered:

- **Managing users and their access** from ArchIM: giving a person an account for a party, suspending it, granting and
  revoking what it may do, with an audit of who changed what.
- **Rights scoped to a resource** ("may edit the catalog of this channel", "may manage this organization's
  contacts"): a role claim in a token cannot say it without one role per resource.
- **Revocation**: a right taken away in the provider stays in already issued tokens until they expire.

The provider must stay replaceable. OpenID Connect standardises sign-in and tokens, not the management of users:
Keycloak, Auth0, Microsoft Entra ID or Zitadel each have their own administration API, and some deployments will give
ArchIM no administrative access to their provider at all.

The [accounts and access archetype](../knowledge-base/archetypes/accounts-and-access.md) keeps the account apart from
the party and has the module that owns a resource take the decision; questions that follow from roles and
relationships ("is this person an employee of that customer") are answered from Party.

## Options

1. **Everything in the provider**: users, roles and groups there, roles in the token. No resource scope, revocation at
   token expiry, and the configuration differs per provider.
2. **An ArchIM module for accounts and permissions, authentication at the provider**: the provider proves who the
   caller is; ArchIM decides what an account may do and tells the modules.
3. **An ArchIM identity provider**: rejected in ADR 0007 (login, credentials, MFA and key management to build and
   secure).

## Decision

Option 2: a new module, **Access** (`archim/access`, its contract package and `archim/access-app`). It amends ADR
0007: modules no longer read the `party_id` and roles claims.

- **Account**: identified by the issuer and the subject of the token (`iss`, `sub`), active or suspended, and linked
  to the `PartyId` it acts for once that link is set. An account without a party acts for nobody: a voter that needs
  a party denies it. The same person signing in through two providers has two accounts.
- **Registration of a person**: by an administrator in ArchIM, or just in time when the person signs in. Just in time
  happens in Access, not in the other modules: after sign-in, a client calls `GET /access/v1/me`, and Access registers
  an unknown subject from a trusted issuer (awaiting activation by an administrator; a deployment may configure an
  issuer whose accounts are active at once). It needs nothing from the provider but standard OpenID Connect, so it works
  with any provider.
- **Machine clients** (customers' systems, Syndication's connectors, client credentials grant): registered by an
  administrator only, with the client's subject, its grants and, when it acts for an organization, its party. There is
  no just-in-time registration without a person signing in. The clients a deployment needs from the start (Syndication's
  connectors first; a module calling another module's API, when one does) are declared in the configuration of
  `access-app`, like the first administrator, with their subject and roles, and registered at deploy. The provider
  directory port manages people, not clients, so the clients themselves are created at the provider: with a provider
  given by address, by the operator, who gives their identifiers to `access-app` and their secrets to the callers
  through the chart's values or existing Secrets; with the Keycloak the chart installs ([ADR
  0020](./0020-deployments-composed-of-chosen-modules.md)), by its realm import, and the chart wires the secrets.
- **Provider directory (port)**: what ArchIM asks of a provider's administration API — invite or create a user,
  disable, enable, send a credentials reset — is one interface in Access, with one adapter per provider and issuer.
  Keycloak is the first adapter. An issuer without an adapter works with just-in-time registration, and its users are
  managed in the provider's own console.
- **Permissions**: each module defines its permissions (for example `party.view`, `party.manage`) and the kinds of
  resource they can be scoped to, in its published language, where its voters use them. At every deploy, the module's
  app sends this catalogue to Access as a Distributed Bus command owned by Access, through its outbox, so it reaches
  Access when Access runs later and replaces the module's previous catalogue (its schema in `access-contract`, as
  Party's commands are Party's, [ADR 0012](./0012-party-accepts-commands-over-the-distributed-bus.md)). Access lists the
  catalogues in its API, which is where user interfaces learn them; Access's code knows no module. A **role** in Access
  is a named set of permissions. Access ships three roles, `administrator`, `editor` and `viewer`; a module's catalogue
  says which of them each of its permissions belongs to by default, and a deployment changes the roles or adds its own.
  A catalogue applies its default roles only to permissions new to Access, so a deployment's change to a role survives
  every later deploy. A permission a new catalogue no longer holds leaves every role, and Access publishes the change of
  each role it left.
  A **grant** gives a role to an account, either everywhere or for one resource (a party, a channel).
- **Published language**: Access publishes public events for accounts (registered, linked to a party, activated,
  suspended), roles (defined, permissions changed, removed) and grants (granted, revoked). A grant names a role, so a
  module resolves its permissions from its projection of the roles, and a changed role takes effect in every module
  without re-publishing its grants. Every module keeps a projection of them, as it does for other modules' public events
  ([ADR 0003](./0003-integration-through-public-events-over-amqp-with-outbox.md)). (Amended by [ADR
  0027](./0027-one-projection-of-access-per-kernel.md): one projection per kernel, in the tables of
  `security-symfony-bundle`, shared by the modules the kernel runs.)
- **In a module**: the token proves the caller (`iss`, `sub`); the user provider loads the account and its grants
  from the module's projection, not from claims. A suspended account is denied (`403`). An account the module does not
  know yet is denied with its own problem type (`account-not-known`): a registration reaches the modules only once its
  public event is projected, so the client retries shortly after, having registered through Access.
  Voters decide from the grants and, for business relationships, from Party's data, as before. The claims `party_id`
  and roles are no longer read.
- **Bootstrap**: the first administrator is named in the configuration of `access-app` (issuer and subject); it holds
  the permission to manage accounts and grants. The deploy that installs Access registers it and the machine clients;
  later deploys do not apply that configuration again, so that what an administrator changed stays changed.
- Access's own API is protected the same way, with its permissions (`access.manage_accounts`, `access.grant`). An
  account grants only what it holds itself — every permission of the role, everywhere or on the resource of the grant
  — and puts into a role only permissions it holds itself, everywhere (it may take away any); the shipped
  `administrator` keeps `access.manage_accounts` and `access.grant`. So the two permissions stay separable: neither
  `access.grant` nor `access.manage_accounts` alone escalates anything.

## Consequences

- Any OpenID Connect provider works for sign-in; administration from ArchIM needs an adapter for that provider.
- A revoked grant or a suspended account reaches every module as fast as a public event, not at token expiry.
- A module's user provider reads its database on each request (one indexed lookup; it may be cached for seconds).
- Asynchronous work still has no security token: who caused a change (account and party) travels in the message
  metadata (ADR 0007).
- One deployment serves one customer ([ADR 0018](./0018-one-deployment-per-customer.md)), so accounts and grants have no
  tenant.

## Next evolution step

- More provider adapters, as deployments need them (Auth0, Microsoft Entra ID, Zitadel).
- Grants that follow from Party's relationships automatically (an employee of an organization gets its role), as a
  process in Access fed by Party's public events.
