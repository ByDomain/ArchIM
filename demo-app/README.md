# archim/demo-app

ArchIM's demo ([ADR 0019](../docs/adr/0019-user-interfaces-on-the-modules-apis.md)): a Symfony application with Twig
acting as a backend for frontend. It signs people in at the OpenID Connect provider as a confidential client
(authorization code with PKCE), keeps their tokens in its session on the server and calls the modules' public HTTP APIs
with their access token, as any other client would. The browser never holds a token. It uses no archim/* package, has
a `vendor/` of its own, and is never published.

So far it signs people in and out and shows who is signed in, as Access tells it (`GET /access/v1/me`). The screens of
the modules come next, module by module, then the demo data.

## Running it

From the root of the repository, next to Access, which it asks who is signed in:

```sh
docker compose --profile apps up -d --build --wait access-api access-commands access-party-events \
    access-provider-directory access-public-events access-republication demo
```

Open http://localhost:55090 and sign in as `anna@example.com` with the password `anna-password`, Access's first
administrator. The port is fixed: the realm's client `archim-demo` sends the browser back to that address only.
`docker compose --profile apps stop demo` stops the demo.

## How it signs in

- `/` and every other page ask for someone signed in: the demo sends the browser to `/sign-in`, which sends it to the
  provider's authorisation endpoint with a code challenge (`S256`), the verifier kept in the session.
- The provider sends the browser back to `/sign-in/callback` with a code. The demo exchanges it, with its secret and
  the verifier, for the person's tokens, reads who they are from the provider's user details (`sub`, `name`) and keeps
  the tokens in its session.
- Before calling a module, the demo refreshes the access token when it ends within 30 seconds, keeping the refresh
  token and the ID token when the provider gives none. A refresh the provider refuses ends the sign-in: the next page
  asks to sign in again.
- Signing out is a form of the demo's own, posted to `/sign-out` with a CSRF token of the session, so that no other
  page can sign the person out. It forgets the tokens and ends the session at the provider too (its end-of-session
  endpoint, with the ID token as the hint), which sends the browser back to `/`.
- The demo reads no claim of the ID token, and so does not validate it: it is only the hint of the end of session.
  Who is signed in comes from the provider's user details, and what they hold from Access, which checks the access
  token. A client that reads the ID token's claims validates it first (signature, `iss`, `aud`, `nonce`).
- The provider's endpoints come from its discovery document (`DEMO_DISCOVERY`), so another provider needs only its
  configuration and a client like `archim-demo`
  ([configuring an OpenID Connect provider](../docs/guides/configuring-an-openid-connect-provider.md#the-clients)).

## Configuration

| Variable | Meaning |
|---|---|
| `APP_SECRET` | Symfony's secret |
| `DEMO_DISCOVERY` | where the demo reads the provider's discovery document: its issuer, or the address at which the demo reaches the provider when the browser reaches it at another (locally `http://keycloak:8080/realms/archim`: the authorisation endpoint is then the browser's, those of the tokens the demo's) |
| `DEMO_CLIENT_ID` | the confidential client the demo signs people in as, `archim-demo` unless given; its tokens carry the audiences of every module the demo calls |
| `DEMO_CLIENT_SECRET` | its secret |
| `DEMO_ACCESS_URL` | where the demo reaches Access's API, for example `http://access-api:8080` |

## Tests

```sh
composer install -d demo-app
demo-app/vendor/bin/phpunit -c demo-app
demo-app/vendor/bin/phpstan analyse -c demo-app/phpstan.neon.dist
demo-app/tests/smoke.sh
```

The unit tests cover the provider's endpoints from discovery, the tokens and their refresh, the calls to the modules
and signing out, with the provider's and the modules' answers mocked. The smoke test builds the image, starts it next
to Access and signs in and out as a browser does, against the local Keycloak. CI runs all of them on every change of
the demo, of Access's runtime package or of what builds and runs the images.
