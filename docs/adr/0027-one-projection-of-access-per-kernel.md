# 0027. One projection of Access per kernel

- Status: Accepted
- Date: 2026-12-11

## Context

Every module authorises its HTTP API from Access's public events (accounts, roles, grants), not from the token's claims
([ADR 0017](./0017-access-module.md)). ADR 0017 has every module keep its own projection of them, as it does for other
modules' public events, and [ADR 0024](./0024-symfony-bundles-between-modules-and-runtime-packages.md) puts that
projection, the user provider reading it and the voter in `security-symfony-bundle`, a shared bundle that uses no
module.

A kernel runs one or several modules on one database ([ADR 0020](./0020-deployments-composed-of-chosen-modules.md)),
and the firewall of each module's API resolves the caller the same way: the same account, the same grants, the same
roles' permissions. A projection per module in one kernel would consume and store the same events once per module.

## Options

1. **A projection per module**: tables with each module's prefix, a consumer and deduplication per module. Every
   module of a kernel holds a copy of the same facts, and the shared user provider must know which module's tables to
   read for which firewall.
2. **One projection per kernel**, in tables of the security bundle (`security_accounts`, `security_grants`,
   `security_roles`), created by its migration, with one consumer (`security.access_events`) and one deduplication.

## Decision

Option 2. `security-symfony-bundle` keeps one projection of Access's public events per kernel, used by every module of
the kernel. Its tables belong to the shared bundle, not to a module, like the runtime's (Ecotone's event store and
outbox, `archim_installations` of [ADR 0026](./0026-installation-owned-by-the-runtime.md)), so modules still share no
tables of their own and each runs alone: a kernel running one module has its own projection.

Each fact keeps the version of the event that set it (an account's status and its party, every grant, every role), so
events arriving out of order (a retry, a re-publication) leave Access's state whatever the topology.

## Consequences

- One consumer to run per kernel, `ecotone:run security.access_events`, whatever modules it runs.
- A module deployed alone and the same module in a monolith resolve the caller identically.
- A module's own rules that need data of another module still use that module's public events in its own projection;
  only Access's facts of authorisation are shared through the bundle.
- The security bundle derives an account's id from the issuer and the subject as Access does, from the derivation
  stated in `access-contract`, never from `archim/access`.
