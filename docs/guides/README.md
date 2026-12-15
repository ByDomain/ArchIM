<p align="center">
  <img src="../archim-logo-dark.svg" alt="ArchIM — Archetype-based Information Management" width="480">
</p>

# Guides

How to run ArchIM, install its modules into an application and deploy them. The rules behind them are in the
[knowledge base](../knowledge-base/README.md): the
[module conventions](../knowledge-base/engineering/module-conventions.md) for how a module is built, the
[target model](../knowledge-base/target-model/README.md) for what each module does.

- [Running ArchIM locally](./running-locally.md) — every module in its own deployment with Docker Compose: the
  infrastructure, the modules' APIs, signing in, the histories a module needs, the demo, the tests.
- [Using a module](./using-a-module.md) — for an application that installs a module package: requirements, its
  bundle in a Symfony kernel, into an existing application (the kernel's connection, the service name, the addresses
  of other modules, the firewall, the ports), wiring Ecotone without Symfony, database, processes, working with other
  modules.
- [Deploying a module](./deploying-a-module.md) — what a deployment needs, the steps of every deployment, a module
  joining a running system (histories, its name on the Distributed Bus, its audience), checking a deployment.
- [Configuring an OpenID Connect provider](./configuring-an-openid-connect-provider.md) — what ArchIM asks of a
  provider, Keycloak's realm, clients and audiences, the first callers registered in Access, another provider.
- [Building a module's bundle and runtime package](./building-a-bundle-and-a-runtime-package.md) — their files and
  tests, and what the repository registers for each, with Ordering as the example.
- [Adding a permission and a voter](./adding-a-permission-and-a-voter.md) — a permission in a module's catalogue,
  checked and tested, and a module's own voter for a rule that follows from its data.

Each runtime package's README (`packages/<module>-app`) has its module's configuration, processes and smoke test, and
each bundle's README (`packages/<module>-symfony-bundle`) its ports, permissions and HTTP API.
