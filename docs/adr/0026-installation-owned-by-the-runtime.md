# 0026. Installation owned by the runtime

- Status: Accepted
- Date: 2026-12-11

## Context

Some of what a deployment configures is meant for the installation of a module only. Access's first administrator and
the machine clients a deployment needs from the start ([ADR 0017](./0017-access-module.md)) are registered from the
configuration of `access-app` by the step of its deploy (`archim:access:deploy`). Applying that configuration at every
deploy would undo what administrators changed since: a role revoked from a configured client would be granted again. So
the configuration is applied until the module is installed, then never again, unless the module is installed from
scratch on an empty database.

That needs a record of the installation in the module's database. Modules share no tables and run alone ([ADR
0004](./0004-deployment-unit-per-module.md)), so there is no central registry; but a kernel runs one or several modules
([ADR 0020](./0020-deployments-composed-of-chosen-modules.md)) on one database, with one `runtime-symfony-bundle` ([ADR
0024](./0024-symfony-bundles-between-modules-and-runtime-packages.md)) that already owns the tables every module of the
kernel uses (Ecotone's event store and outbox). The first installation of a whole system is to be led by an
installation wizard later, from the command line or over HTTP.

## Options

1. **A table per module** (`access_installation` in Access's bundle). Each module that needs it invents its own.
2. **One table of the runtime** (`archim_installations`: the module, when it was installed), created by the runtime's
   migration, with a service every module's bundle uses.
3. **An event in the module's stream** ("Access installed"). The installation is not a fact of the module's domain; it
   would enter its private events and the history it re-publishes.

## Decision

Option 2. The runtime owns installation: `runtime-symfony-bundle` holds `Installations`, on the kernel's connection, and
its migration creates `archim_installations` (one row per module of the kernel, keyed by the module's name). A module's
deploy step asks whether its module is installed, applies the configuration meant for the installation while it is not,
and records the installation once all of it is done, so that an installation refused in part is completed by deploying
again. The first installation stands: recording it again changes nothing.

The mechanism is the same whatever the topology: a monolith runs one kernel and one runtime with a row per module; a
deployment per module runs a runtime per kernel, each with its own table and its module's row.

## Consequences

- The runtime has Doctrine migrations of its own, run with the modules' migrations of the kernel.
- Access is the first user. Its deploy step replaces Access's catalogue at every deploy and registers the configured
  accounts at the installation only.
- The installation wizard is to build on `Installations`, as the place where a kernel knows what is installed.
- An operator who wants the configuration applied again installs from scratch, on an empty database; removing a
  module's row by hand applies it again to accounts that may have changed since, which no deploy does.
