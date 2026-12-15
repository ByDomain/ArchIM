<p align="center">
  <img src="docs/archim-logo-dark.svg" alt="ArchIM — Archetype-based Information Management" width="480">
</p>

# ArchIM

Archetype-based Information Management: product information management (PIM) and customer relationship management
(CRM) built from software archetypes, as modules developed in one monorepo and deployed separately.

Start with the [target model](./docs/knowledge-base/target-model/README.md) and the
[roadmap](./docs/knowledge-base/target-model/roadmap.md), then the rest of the knowledge base. An application that
installs a module starts with the [guides](./docs/guides/README.md): running ArchIM locally, using a module and
deploying it.

## Packages

Each library is published on its own ([ADR 0014](./docs/adr/0014-publishing-the-packages.md)).

| Package | What it is |
|---|---|
| [`archim/party`](./packages/party) | Party archetype: persons and organizations, roles, relationships, addresses, identifiers, capabilities |
| [`archim/product`](./packages/product) | Product archetype: versioned definitions of products and packages and their relationships |
| [`archim/product-attribution`](./packages/product-attribution) | the parties behind a product (manufacturer, brand owner, importer), over Product and Party |
| [`archim/catalog`](./packages/catalog) | Catalog (PIM): offers per channel, market and language, categories, search, completeness |
| [`archim/crm`](./packages/crm) | CRM over Party: interactions, consents, leads and opportunities |
| [`archim/ordering`](./packages/ordering) | Ordering archetype: orders coordinating their fulfillment, also across deployments |
| [`archim/access`](./packages/access) | accounts of any OpenID Connect provider, the parties they act for, roles of the modules' permissions and grants |
| [`archim/access-keycloak`](./packages/access-keycloak) | Keycloak as Access's provider directory: invitations, disabling and enabling people, credentials resets |
| `archim/<module>-contract` | the JSON Schemas of a module's messages, for contract tests ([party](./packages/party-contract), [product](./packages/product-contract), [product attribution](./packages/product-attribution-contract), [catalog](./packages/catalog-contract), [crm](./packages/crm-contract), [ordering](./packages/ordering-contract), [access](./packages/access-contract)) |
| [`archim/messaging`](./packages/messaging) | messaging between deployments: public events, outbox, replies, re-publication |
| [`archim/personal-data`](./packages/personal-data) | personal data sealed with a key per party and erased by forgetting it |
| [`archim/common`](./packages/common) | shared kernel: generic value types and Ecotone helpers |
| [`archim/testing`](./packages/testing) | test helpers of the modules: Ecotone Lite set up for a module, contract tests against JSON Schemas, a test issuer of access tokens |

## Documentation

| Directory | What you find there |
|---|---|
| [guides/](./docs/guides/README.md) | running ArchIM locally, installing a module into an application, deploying a module |
| [knowledge-base/](./docs/knowledge-base/README.md) | target model and roadmap, engineering practices, modeling guidelines, archetypes |
| [adr/](./docs/adr/README.md) | architecture decision records and the list of open decisions |
| [architecture/](./docs/architecture/README.md) | C4 diagrams (PlantUML skins; diagrams are added per module) |

## License

Apache License 2.0, for the repository and every package: see [LICENSE](./LICENSE).
