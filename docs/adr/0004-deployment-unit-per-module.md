# 0004. Deployment unit per module

- Status: Accepted; amended by [0016](./0016-runtime-packages.md) and
  [0020](./0020-deployments-composed-of-chosen-modules.md)
- Date: 2026-11-24

## Context

Packages in `packages/` hold the domain, the Ecotone handlers and the module's adapters. A deployable module also
needs a runtime: a Symfony kernel, configuration per environment, routing, migrations, process definitions (HTTP,
outbox forwarder, consumers) and a container image.

Two forces shape where the runtime lives:

- generic modules are libraries that may be reused on their own; a library should not drag the runtime's
  dependencies with it;
- the repository should stay simple: every module in one place.

Note that the module packages are not framework-free anyway: `packages/party` and `packages/product` already require
`ecotone/symfony-bundle`. (Since [ADR 0015](./0015-tests-on-the-lowest-and-highest-dependencies.md) they no longer do:
their code does not use it, and the runtime that does requires it.)

## Options

1. **`apps/<module>/` next to `packages/`**: a separate top-level directory for runtimes.
2. **A runtime package next to the module package, both in `packages/`**: `packages/<module>` (library) and
   `packages/<module>-app` (runtime).
3. **Runtime inside the module package**: one directory per module; the package's `require` carries the runtime
   dependencies, and its distribution as a library must exclude application files (`export-ignore`).
4. **One application with modules switched on by configuration**: every deployment carries every module's code.

## Decision

Option 2. Everything lives in `packages/`:

```
packages/
  common/                 shared kernel (library)
  party/                  archim/party                — "type": "library"; domain, published language, adapters
  party-app/              archim/party-app            — "type": "project"; kernel, config, migrations, Dockerfile
  product/
  product-app/
  …
```

- A `*-app` package requires its module package (and `common`) and contains no domain logic. (Amended by [ADR
  0024](./0024-symfony-bundles-between-modules-and-runtime-packages.md): the module's Symfony bundle,
  `packages/<module>-symfony-bundle`, sits between them; the app requires the bundle and holds the kernel, the
  configuration, the image and the processes.)
- One container image per `*-app`, built only when the app, its module package or a package they depend on changed
  (a path filter in the GitHub Actions workflow on `packages/<module>/**`, `packages/<module>-app/**` and the packages
  it depends on). The same image runs
  the HTTP API, the outbox forwarder and the consumers as separate processes. (Amended by [ADR
  0016](./0016-runtime-packages.md) and [ADR 0020](./0020-deployments-composed-of-chosen-modules.md): every build
  produces the image of every runtime package from one commit under one tag, whether its contents changed or not, and
  each process runs in a container of its own.)
- `*-app` packages are excluded with `MBConfig::packageDirectoriesExcludes()` if packages are ever split into separate
  repositories. (Since [ADR 0016](./0016-runtime-packages.md) they are always excluded.)
- The demo user interface of [ADR 0019](./0019-user-interfaces-on-the-modules-apis.md) is a runtime package too
  (`packages/demo-app`), though no module stands behind it. (Since phase 11f, part 1, it is `demo-app` in the
  repository's root: `packages/` holds what is published, [ADR 0028](./0028-examples-of-deployments.md).)

## Consequences

- One directory for all modules, and still a clear line between what may be reused (`packages/<module>`)
  and how ArchIM runs it (`packages/<module>-app`).
- Runtime dependencies (framework bundles, runtime, logging, drivers) stay in the app's `composer.json`, not in the
  library's.
- monorepo-builder merges `*-app` requirements into the root `composer.json` like any other package; that is fine for
  development. (Amended by [ADR 0016](./0016-runtime-packages.md): the apps are excluded from monorepo-builder, add
  nothing to the root `composer.json` and keep a lock of their own.)

## To verify with the first runtime package (`packages/party-app`)

- How an app image resolves the local packages it requires: Composer `path` repositories in the app's
  `composer.json`, or an image built from the root `composer.json` with only the app's autoload and dependencies
  (see [runtime and deployment](../knowledge-base/target-model/roadmap.md#phase-11--runtime) in the roadmap).
  Answered by [ADR 0016](./0016-runtime-packages.md): `path` repositories with versions of their own and a lock per
  app.
