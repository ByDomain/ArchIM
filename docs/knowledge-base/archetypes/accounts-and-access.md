# Accounts and access

Accounts and access cover who may sign in (authentication), on whose behalf they act, and what they may do with which resource (authorization) — kept apart from, but resting on, the [Party](party.md) model.

## Principles

- A user is someone who has an account; a customer is someone who buys. A customer can exist without an account. Not every party to an order is a registered user.
- Security and authentication settings are associated with a Party but have their own rules and lifecycle — they do not belong to the Party aggregate.
- Party is the authorization layer: processes ask Party whether a party has a role, instead of keeping their own user and role tables. There is no separate "CRM user" and "logistics user" — there is one Party with many roles.
- Complex authorization is a process that follows from relationships (for example approval by a superior).
- The authorization module supplies data, but the decision is taken by the module on its own ground.

## Anti-patterns

- The user from the identity system as the centre of CRM, ordering and billing — it loses cohesion.

## In ArchIM

**Status: decided, not implemented.** Every ArchIM module exposes an HTTP API, so authentication and authorisation are needed from the first deployment. Sign-in stays with an external OpenID Connect provider ([ADR 0007](../../adr/0007-authentication-with-symfony-security.md)); accounts, roles and grants are kept in the Access module ([ADR 0017](../../adr/0017-access-module.md)). An account references the `PartyId` it acts for, once linked; the module that owns a resource takes the decision, and authorisation questions ("does this party have role X towards Y") are answered by Party. See [identity and access](../target-model/contexts/identity-and-access.md).
