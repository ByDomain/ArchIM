# 0023. Provider adapters in packages of their own, tested against the provider

- Status: Accepted
- Date: 2026-12-04

## Context

[ADR 0017](./0017-access-module.md) made the administration of users at an OpenID Connect provider a port of Access,
the provider directory, with one adapter per provider; Keycloak is the first. Access itself is a library with no HTTP
client: its port is called on its own `access.provider_directory` channel and tested with an in-memory adapter.

An adapter talks HTTP to an API that differs per provider and per version (Keycloak 26.8 accepts a token on its
administration API only with the `kc-admin-api` client scope), and part of what it does happens outside the provider:
an invitation and a credentials reset are mails. The apps of phase 11 also need tokens signed as a provider signs
them, for their scenarios, without a provider running ([ADR 0007](./0007-authentication-with-symfony-security.md)).

## Options

Where an adapter lives:

1. **In Access** (`ArchIM\Access\Infrastructure\ProviderDirectory\Keycloak`): no new package, but Access depends on
   an HTTP client, and every further provider adds code and dependencies to every deployment of Access.
2. **A package per provider** (`archim/access-<provider>`): Access stays without HTTP; a deployment installs the
   adapters of the providers it trusts.

How an adapter talks HTTP: Symfony HttpClient's contracts (`HttpClientInterface`, with `MockHttpClient` for unit
tests), or PSR-18 with PSR-17 factories (framework neutral, more code, one more implementation to choose).

How the mails are tested: Mailpit as the realm's SMTP server, read through its API; or only the state in the provider,
leaving the sending untested.

Where the test issuer lives: in `archim/testing`, next to the other test helpers; or in a package of its own.

## Decision

- **A package per provider**: `packages/access-keycloak` (`archim/access-keycloak`, `ArchIM\AccessKeycloak`), split
  and published like every library. It requires Access, for the port, and no other module; no module requires it; an
  app maps the issuer to it by configuration (`ProviderDirectories`). `phparkitect.php` holds both rules.
- **Symfony HttpClient's contracts**: the adapter requires `symfony/http-client-contracts` only; the apps of
  [ADR 0016](./0016-runtime-packages.md) bring the client.
- **Tested against the provider**: Keycloak and Mailpit run in `compose.yaml`, Keycloak with the realm `archim`
  imported from `docker/keycloak` (the adapter's client, a client for tests and local tools, an example machine
  client, a test user) and its mail going to Mailpit. The integration group runs them in CI from the same file, with
  `docker compose up --wait`, since a service container cannot be told to import a realm. An adapter's integration
  tests check what the provider holds and the mail that arrived.
- **The test issuer in `archim/testing`** (`ArchIM\Testing\Token\TestIssuer`): access tokens signed with RS256 by a
  key made once per test run, its key set, and forged tokens signed with another key under the same key id. RS256 is
  what Keycloak signs with by default and needs no extension beyond OpenSSL.

## Consequences

- Access and the deployments that administer users in their provider's console carry no HTTP client and no adapter.
- Each adapter is one more split repository (`github.com/ByDomain/archim-access-<provider>`), created before the push
  that adds it.
- The integration group needs Keycloak and Mailpit besides PostgreSQL and RabbitMQ; locally
  `docker compose up -d keycloak mailpit`. A Keycloak upgrade is checked by the adapter's integration tests.
- The secrets in `docker/keycloak` are for the local environment and the tests only; a deployment's Keycloak and its
  clients come from the deployment's chart ([ADR 0020](./0020-deployments-composed-of-chosen-modules.md)).
- A token of the test issuer and one of Keycloak carry the issuer and subject an account is identified by, so the
  scenarios of the apps can stand in for Keycloak.

## Next evolution step

Wire the adapter in `access-app` for the issuer it serves (phase 11b), and validate the test issuer's tokens with the
`oidc` handler of every app's firewall (phase 11c). Further adapters follow as deployments need them (Auth0, Microsoft
Entra ID, Zitadel).
