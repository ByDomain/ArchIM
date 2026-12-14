<p align="center">
  <img src="../archim-logo-dark.svg" alt="ArchIM — Archetype-based Information Management" width="480">
</p>

# Architecture decision records

Each decision is recorded with its context, the options considered, the consequences, and the next step of its
evolution (see [comparing options, ADRs, reversibility](../knowledge-base/modeling/10-comparing-options-adrs-reversibility.md)).
File names: `NNNN-short-title.md`. A superseded ADR stays, with a link to the one that replaces it.

| ADR | Title | Status |
|---|---|---|
| [0001](./0001-monorepo-with-separately-deployable-modules.md) | Monorepo with separately deployable modules | Accepted |
| [0002](./0002-ecotone-open-source-first.md) | Ecotone open-source features first | Accepted |
| [0003](./0003-integration-through-public-events-over-amqp-with-outbox.md) | Integration through public events over AMQP with an outbox | Accepted |
| [0004](./0004-deployment-unit-per-module.md) | Deployment unit per module | Accepted |
| [0005](./0005-product-references-parties.md) | Product references parties | Superseded by [0021](./0021-product-attribution-module.md) |
| [0006](./0006-ordering-across-deployments.md) | Ordering across deployments | Accepted |
| [0007](./0007-authentication-with-symfony-security.md) | Authentication with Symfony Security and OIDC access tokens | Accepted |
| [0008](./0008-erasure-of-personal-data-by-crypto-shredding.md) | Erasure of personal data by crypto-shredding | Accepted |
| [0009](./0009-event-sourced-product-definitions-with-immutable-versions.md) | Event-sourced product definitions with immutable versions | Accepted |
| [0010](./0010-initial-state-of-a-new-consumer-of-public-events.md) | Initial state of a new consumer of public events | Accepted |
| [0011](./0011-personal-data-in-crm-by-crypto-shredding.md) | Personal data in CRM by crypto-shredding | Accepted |
| [0012](./0012-party-accepts-commands-over-the-distributed-bus.md) | Party accepts commands over the Distributed Bus | Accepted |
| [0013](./0013-message-contracts-in-packages-of-their-own.md) | Message contracts in packages of their own | Accepted |
| [0014](./0014-publishing-the-packages.md) | Publishing the packages | Accepted |
| [0015](./0015-tests-on-the-lowest-and-highest-dependencies.md) | Tests on the lowest and highest dependencies, without a lock file | Accepted |
| [0016](./0016-runtime-packages.md) | Runtime packages | Accepted |
| [0017](./0017-access-module.md) | Access: accounts and permissions, with any OpenID Connect provider | Accepted |
| [0018](./0018-one-deployment-per-customer.md) | One deployment per customer | Accepted |
| [0019](./0019-user-interfaces-on-the-modules-apis.md) | User interfaces on the modules' HTTP APIs, starting with a demo application | Accepted |
| [0020](./0020-deployments-composed-of-chosen-modules.md) | Deployments composed of the modules a customer chooses | Accepted |
| [0021](./0021-product-attribution-module.md) | Product attribution: product–party links as a module of their own | Accepted |
| [0022](./0022-mutation-testing-with-infection.md) | Mutation testing with Infection, outside the gates | Accepted |
| [0023](./0023-provider-adapters-in-packages-of-their-own.md) | Provider adapters in packages of their own, tested against the provider | Accepted |
| [0024](./0024-symfony-bundles-between-modules-and-runtime-packages.md) | Symfony bundles between the modules and their runtime packages | Accepted |
| [0025](./0025-asynchronous-changes-through-the-http-api.md) | Asynchronous changes through the HTTP API | Proposed |
| [0026](./0026-installation-owned-by-the-runtime.md) | Installation owned by the runtime | Accepted |
| [0027](./0027-one-projection-of-access-per-kernel.md) | One projection of Access per kernel | Accepted |
| [0028](./0028-examples-of-deployments.md) | Examples of deployments | Accepted |

## Open decisions

- Adoption of the Ecotone Enterprise licence (planned later; supersedes 0002).

## Template

```markdown
# NNNN. Title

- Status: Proposed | Accepted | Superseded by NNNN
- Date: YYYY-MM-DD

## Context
## Options
## Decision
## Consequences
## Next evolution step
```
