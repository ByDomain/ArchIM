# 0019. User interfaces on the modules' HTTP APIs, starting with a demo application

- Status: Accepted
- Date: 2026-12-03

## Context

ArchIM needs a user interface to show what the modules do: first as a demo, later as a product. The first one is to
be a PHP application with server-side views, but a single-page application or a mobile application may follow, and
must not need anything the first one did not.

Every module has its own HTTP API ([ADR 0016](./0016-runtime-packages.md)), each accepting tokens for its own audience
([ADR 0007](./0007-authentication-with-symfony-security.md)). A screen often shows data of several modules (a product
with its catalog entries and its parties).

## Options

1. **A backend for frontend** (BFF): a server-side application signs the user in, keeps the tokens on the server and
   calls the modules' APIs.
2. **A single-page application** calling the modules directly, with tokens in the browser and CORS in every module.
3. **Views inside the modules**: each `*-app` renders its own pages; no common interface, and the views reach past
   the API.

## Decision

Option 1 for the demo; the rules below keep option 2 and mobile applications open.

- **API first**: a user interface reads and changes data only through the modules' public HTTP APIs, as any other
  client would. Nothing is added to a module for one interface's sake that is not part of its API, so a SPA or a
  mobile application can do the same with the same contracts.
- **Demo application**: `demo-app` in the repository's root (`"type": "project"`, not published; first planned as
  `packages/demo-app`, [ADR 0028](./0028-examples-of-deployments.md)), Symfony with Twig and Symfony UX
  (Turbo, Stimulus). It signs users in at the OpenID Connect provider (authorization code flow with PKCE, as a
  confidential client), keeps the session on its server and calls the modules with the user's access token. The
  browser never holds a token. It signs in with `knpuniversity/oauth2-client-bundle` and `league/oauth2-client`,
  finding the provider's endpoints in its discovery document, so another provider needs no code of its own.
- **Tokens for several modules**: the demo asks the provider for an access token whose `aud` lists the modules it calls.
  Each module still checks that its own audience is among them: Symfony's `oidc` handler uses web-token's
  `AudienceChecker`, which accepts an `aud` array containing the configured audience. Where a provider cannot issue such
  tokens, the client exchanges tokens per module (OAuth 2.0 Token Exchange).
- **Future clients**: a SPA or a mobile application is a public client (authorization code flow with PKCE, no secret);
  the modules then allow its origin through configurable CORS. A BFF of its own remains possible.
- **Demo data**: loaded through the modules' APIs by a console command of the demo, so that it exercises the same
  path as users.

## Consequences

- Every screen of the demo is proof that the APIs suffice; a gap found there is an API change, made by the rules of
  [HTTP API changes](../knowledge-base/engineering/http-api-changes.md).
- A screen with data of several modules makes several HTTP calls; the demo composes them server-side.
- A token valid for several modules can be replayed against any of them; tokens stay short-lived (ADR 0007), and a
  client that calls one module asks for that audience only.

## Next evolution step

- A product user interface, once the demo has shown which screens matter; whether it stays a BFF or becomes a SPA is
  decided then.
