# 0002. Ecotone open-source features first

- Status: Accepted
- Date: 2026-11-24

## Context

Ecotone is the core of the architecture: the messaging service layer (command, query and event buses, gateways,
asynchronous channels) and the building blocks for aggregates, sagas and projections. Ecotone offers an Enterprise
licence; ArchIM starts on free solutions and will move to Enterprise later.

## Decision

Use only features available under the Apache-2.0 licence until the Enterprise licence is adopted. The list of
Enterprise-only features that must not be used, verified in the installed version, is kept in
[module conventions](../knowledge-base/engineering/module-conventions.md#ecotone-licence-boundary).

## Consequences

- Multi-step processes are sagas in the owning module, not Orchestrators.
- Inter-module messaging uses DBAL channels as an outbox and the plain Distributed Bus over AMQP, not the Distributed
  Bus with Service Map.
- Read models use standard projections; partitioned, streaming and polling projections wait for the licence.
- A forbidden feature fails at boot with a `LicensingException`, so violations are caught by the first test that boots
  the module's configuration.

## Next evolution step

Adopt the Enterprise licence when a named need appears (see the [roadmap](../knowledge-base/target-model/roadmap.md),
phase 10) and record it in an ADR that supersedes this one.
