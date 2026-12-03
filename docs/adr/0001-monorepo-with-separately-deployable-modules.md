# 0001. Monorepo with separately deployable modules

- Status: Accepted
- Date: 2026-11-24

## Context

ArchIM delivers PIM and CRM as modules built on archetypes (Party, Product, …). Each module must be deployable on its
own, because customers may use only some of them and because generic modules (Party, Product) serve several specific
ones. At the same time one small team develops all modules, and changes often touch a module and the shared kernel
together.

## Options

1. One repository per module — independent from the start, but every cross-module change becomes several merge
   requests and dependency bumps.
2. A modular monolith deployed as one application — simplest to run, but separate deployment would have to be
   retrofitted later.
3. A monorepo of packages (`symplify/monorepo-builder`), each package a bounded context, each module built into its
   own deployment unit.

## Decision

Option 3. Every module is a package in `packages/<module>` with its own `composer.json` and namespace
`ArchIM\<Module>`. Modules integrate only through HTTP APIs and public events
([0003](./0003-integration-through-public-events-over-amqp-with-outbox.md)), never through shared tables or streams.
The code is hosted on GitHub; CI runs on GitHub Actions (`.github/workflows/ci.yml`).

## Consequences

- Development feels like one monolith (one checkout, one `composer install`, one test run), while boundaries are
  enforced by architecture tests and by the absence of shared storage.
- monorepo-builder releases all packages with one version; deployment is per module and triggered by changes.
- `packages/common` must stay a small, generic shared kernel, otherwise it couples every deployment.

## Next evolution step

If modules have to be consumed as separate Composer packages, split packages into read-only repositories in CI with
monorepo-builder's GitHub split action (or `splitsh-lite`). Taken in [ADR 0014](./0014-publishing-the-packages.md).
