# 0018. One deployment per customer

- Status: Accepted
- Date: 2026-12-03

## Context

Multi-tenancy has been an open decision since the first ADRs. It shapes the token (a tenant claim,
[ADR 0007](./0007-authentication-with-symfony-security.md)), every table and projection, the event streams and the
model of accounts and permissions ([ADR 0017](./0017-access-module.md)). The runtime packages are about to be built
([ADR 0016](./0016-runtime-packages.md)).

## Options

1. **One deployment per customer**: every customer gets its own set of module deployments, databases and broker
   virtual host. Data has no tenant.
2. **Tenant-aware modules**: one deployment serves many customers; every aggregate, row, stream, message and token
   carries a tenant, and every query filters by it.

## Decision

Option 1, for now.

- No tenant in tokens, accounts, grants, tables, streams or messages.
- A customer's deployment is configured, not coded: its own databases, broker virtual host, OpenID Connect issuers
  and first administrator.

## Consequences

- No tenant leaks between customers can happen in code, because the data of two customers never meets.
- Each customer costs a full set of deployments; running many small customers is expensive.
- Moving to option 2 later touches every module's data and messages. Ecotone's multi-tenant projections are an
  Enterprise feature ([ADR 0002](./0002-ecotone-open-source-first.md)).

## Next evolution step

Reconsider when ArchIM is to be offered as a shared service to many customers.
