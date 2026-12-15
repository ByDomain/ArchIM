# 0028. Examples of deployments

- Status: Accepted
- Date: 2026-12-12

## Context

A kernel runs one module or several ([ADR 0020](./0020-deployments-composed-of-chosen-modules.md)): the modules'
bundles are topology-agnostic and the deployment's configuration decides
([ADR 0024](./0024-symfony-bundles-between-modules-and-runtime-packages.md)). A runtime package (`packages/*-app`,
[ADR 0016](./0016-runtime-packages.md)) runs one module and proves it runs alone. Nothing proved
the other end: several modules installed in one kernel, as one installation, with one service name, one database and
one broker.

Several modules in one kernel meet limits that one module alone never does: one Ecotone service configuration per
kernel, one Distributed Bus consumer listening at the kernel's service name (a command targeted at another name is
refused), one outbox, the projection of Access shared by every module
([ADR 0027](./0027-one-projection-of-access-per-kernel.md)), every module's API behind its own firewall and audience. A
bundle's own tests never meet them, and no module's bundle may use another module, even in tests.

## Options

1. **Scenarios in one module's bundle**, requiring the other bundles for development. The bundle's tests then know
   other modules, against the boundaries of [ADR 0024](./0024-symfony-bundles-between-modules-and-runtime-packages.md).
2. **A runtime package of several modules**, with its own lock and image. A deployment to maintain, built before its
   need.
3. **An example of a deployment**: a package of tests only, `packages/<topology>-example`, whose kernel installs the
   modules' bundles as an application would, with Behat scenarios through their APIs, the Distributed Bus and
   re-publication on PostgreSQL and RabbitMQ.

## Decision

Option 3. `monolith-example` is ArchIM deployed as a monolith: Party, Product and Product attribution in one
kernel whose service name, `monolith`, is none of theirs, so each module is reached at the address the configuration
gives it (`module_addresses`). Its scenarios cover a command another deployment sends Party over the Distributed Bus,
the public events of Party and Product reaching Product attribution through the broker, and the re-publication of
their history to Product attribution deployed after them. The example grows with the modules: a module that gets a
bundle joins its kernel and its scenarios.

An example is part of the monorepo's tooling (the root `vendor/`, `composer dependencies`, phparkitect) but is never
split nor published, as a runtime package is not; it has no PHPUnit suite, and CI runs its scenarios in the Behat job,
on the lowest and the highest dependencies. An example lives in the repository's root (`<topology>-example/`), not in
`packages/`, which holds what is published: the libraries and the runtime packages whose images are published (moved
there in phase 11f, part 1, with the demo of [ADR 0019](./0019-user-interfaces-on-the-modules-apis.md) beside it).

## Consequences

- The modules' bundles are proven to install together, with nothing in them knowing they do.
- The modules still tell each other only through the broker in one kernel: the example's scenarios advance only by
  running the kernel's processes (the outbox forwarders, the Distributed Bus consumer, the modules' channels).
- The Behat job of CI has RabbitMQ.
- Another topology gets its own example, under its own name.
