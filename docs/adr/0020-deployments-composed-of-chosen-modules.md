# 0020. Deployments composed of the modules a customer chooses

- Status: Accepted
- Date: 2026-12-03

## Context

Every module runs from its own runtime package ([ADR 0016](./0016-runtime-packages.md)) and one deployment serves one
customer ([ADR 0018](./0018-one-deployment-per-customer.md)). Customers do not all need the whole system: one wants
PIM and CRM together, another only parties and products. Installing ArchIM has to be a choice of modules, not a build.

## Options

1. **One image of the whole system**, with modules switched on by configuration: simple to ship, but every customer
   runs and patches code it does not use, and the modules stop being deployable on their own.
2. **One image per runtime package**, combined by the customer's deployment description: a Docker Compose file or a
   Helm chart lists the modules wanted, and only those run.

## Decision

Option 2.

- **One image per runtime package**: `ghcr.io/bydomain/archim-<name>-app` for every module, Access and the demo. The
  processes of a module (HTTP API, outbox forwarder, consumers, migrations) are separate containers started from the
  same image with different commands, so they scale and restart apart.
- **Composition by description**: ArchIM ships a reference `compose.yaml` and a Helm chart in which every module other
  than the default ones is optional (`<module>.enabled`). A customer's deployment enables the modules it uses on top of
  the default ones.
- **Default modules**: Party and Product, with Access, run in every deployment and form the default selection: managing
  parties and products needs no other module. Neither has an upstream ([ADR
  0021](./0021-product-attribution-module.md)). They are the base the other modules build on, so an upstream a module
  needs from them is always present.
- **Optional modules**: Ordering (it orchestrates processes, which managing parties and products does not need) and the
  modules that combine the default ones into a function of their own, Product attribution ([ADR
  0021](./0021-product-attribution-module.md)), Catalog and CRM, run only when enabled. Syndication joins them in phase
  9. The demo of [ADR 0019](./0019-user-interfaces-on-the-modules-apis.md) is not a module: the reference `compose.yaml`
  runs it, and the chart offers it as an option that is off by default.
- **What every selection needs**: Access and an OpenID Connect provider (every API is protected), PostgreSQL (a
  database per module) and RabbitMQ (public events). These are either part of the chart or the customer's own, given
  by connection settings.
- **Dependencies are explicit**: each module's documentation and chart state which other modules it needs and which it
  uses when present. An optional module may need another optional one; a selection that misses a required module fails
  at install, not at runtime.
- **Testing a selection**: a module with no upstream (Party, Product) is tested in isolation. A module that builds on
  others is tested in its own context, with the upstreams' public events and APIs as its input, and checked against
  their contracts ([ADR 0013](./0013-message-contracts-in-packages-of-their-own.md)): its tests require the owner's
  contract package and validate what they send and expect against the owner's schemas. Selections are therefore not
  tested as every combination of modules; a few end-to-end scenarios run on the default selection and on the full
  system.
- **Every image, every version**: images are never built per change. Every build produces the image of every runtime
  package from one commit and gives them all the same tag, so that a deployment never mixes an image of one version with
  images of another and no image lags behind the rest: a merge to `master` pushes every image as `dev-master`, replacing
  the previous one, so that `dev-master` is always the current state of `master` and is not a release; the release tag
  `v0.2.0` pushes every image as `0.2.0` and moves `latest` to it. `latest` moves only when the release is the highest
  version, so a patch of an older line (`0.1.5` after `0.2.0`) does not take it. Images carry the version and the commit
  as OCI labels, so a `dev-master` image still tells which commit it was built from. On `master` as at a release,
  nothing is pushed until every image has built, and the pushing job runs in one concurrency group per ref with
  `cancel-in-progress: false`, so the pushes of two commits never overlap and a push is never cut off. While a push
  runs, `dev-master` changes image by image for a few seconds; the commit label tells which commit each image holds.
  Version tags are pushed once and are not affected.
- **A release publishes the images**: the release tag of the monorepo, which splits and publishes the libraries ([ADR
  0014](./0014-publishing-the-packages.md)), builds every image and pushes it to `ghcr.io`, so that one release is one
  complete set of images under one number. The release is one workflow in which every image is built first; only when
  all of them built does it split the libraries and push the images, so a failed build stops the release before anything
  is published. The split of a tag therefore moves into the release workflow: the split workflow keeps the pushes to
  `master` only, which amends the trigger of [ADR 0014](./0014-publishing-the-packages.md). A version tag is never
  re-pushed (only `dev-master` and `latest` move); a release that fails after publishing began is repaired by the next
  patch release. Only the job that pushes images gets `packages: write`, in an environment admitting `v*` tags and
  `master` like the split's; the workflow's token stays read-only otherwise. The chart released with the same tag pins
  that set by its version, never by `latest`.

How the chart runs a selection:

- **Optional modules among themselves**: decided per module when its runtime package is built and stated in its
  documentation and chart. By default a module only enriches its data from another optional module when both run (CRM
  shows Ordering's orders if Ordering runs) and does not require it. Catalog uses Product attribution this way: without
  it a product has no parties in Catalog, so a channel's completeness rule asking for a party in a role is configured
  only where Product attribution runs.
- **Naming a selection**: the chart's module flags are the base; the chart also ships a few presets as values files (the
  default selection, PIM, CRM, the full system), which only set flags.
- **Infrastructure**: by default the chart only takes the addresses and credentials of PostgreSQL, RabbitMQ and the
  OpenID Connect provider, as a customer's production runs them. For demos and tests it can install them as optional
  subcharts (Keycloak with a realm for ArchIM). One PostgreSQL server serves a deployment, with a database and a user
  per module; a module never reads another's database.
- **Migrations and post-deploy steps**: a module's migrations run as a Kubernetes Job from the module's image, a Helm
  `post-install` and `pre-upgrade` hook. On the first install the Job runs once the release's Secrets, ConfigMaps and
  the bundled PostgreSQL exist, and waits for the database to accept connections; the module's processes start at the
  same time: the API reports itself not ready until the schema is at the latest migration its image holds, and the
  forwarder and consumers wait for it the same way before they take a message. On an upgrade the Job runs before the
  new version starts, with the settings of the release being replaced; a change of the database settings is therefore a
  release of its own. Re-publication of upstreams' history to a module enabled later
  ([ADR 0010](./0010-initial-state-of-a-new-consumer-of-public-events.md)) stays a post-deploy step an operator starts,
  as ADR 0010 decides: the chart offers it as a Job to run by hand, not as a hook, since enabling a module is an upgrade
  of the release and Helm cannot tell that a module was just enabled.
- **User interfaces over a selection**: the demo learns which modules run from its configuration, set by the chart from
  the module flags, and hides the rest. A discovery endpoint comes with the first single-page or mobile client.
- **Upgrades**: the modules of one deployment always run one release; a chart release moves them together. Versioned
  events and APIs make mixed releases possible during an upgrade, but they are not a supported state.
- **Retention**: a scheduled workflow deletes from `ghcr.io` untagged images older than 30 days that no tagged image
  index references (the per-platform images of a multi-platform image are untagged); version tags, `dev-master` and
  `latest` are never deleted.
- **Where the chart lives**: in this repository (`deploy/helm`); its version is the release version, and the release
  workflow publishes it to `ghcr.io` as an OCI chart together with the images.

## Consequences

- A customer runs and updates only what it uses; adding a module later is enabling it and letting its projections catch
  up from the public events of the modules already running ([ADR
  0010](./0010-initial-state-of-a-new-consumer-of-public-events.md)).
- A selection is as sound as the contracts between its modules: a contract a module breaks fails its owner's contract
  tests and its consumers' tests, before any selection is installed.
- Support works with one version number per customer, which names every image and the chart.
- An image is rebuilt and re-tagged even when nothing in it changed; layer caching keeps that cheap, and identical
  layers cost no storage in the registry.

## Next evolution step

- The first deployment of the default selection, from the chart, to a staging environment.
- A discovery endpoint of the modules present, once a single-page or mobile client needs it.
