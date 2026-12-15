# Configuring an OpenID Connect provider

ArchIM signs nobody in. People and machines sign in at an OpenID Connect provider, and every module's API accepts the
access tokens it issues ([ADR 0007](../adr/0007-authentication-with-symfony-security.md)); what a caller may do then
comes from its account in Access, never from the token's claims
([ADR 0017](../adr/0017-access-module.md)). This guide is what a provider has to give, with Keycloak as the example:
the realm `docker/keycloak/archim-realm.json`, imported by the Keycloak of `compose.yaml`, is a working one.

## What ArchIM asks of a provider

- **Discovery**: the provider publishes its configuration and keys under its issuer
  (`<issuer>/.well-known/openid-configuration`); a module finds the keys there.
- **One issuer, as the tokens name it**: a module trusts the issuer it is configured with (`<MODULE>_ISSUER`) and
  compares it with the token's `iss` exactly, so the provider names one issuer whichever address a token is asked
  for at. A deployment that reaches the provider at another address fetches its discovery document there
  (`<MODULE>_DISCOVERY`, the issuer unless given).
- **Asymmetric signatures**: the modules accept `RS256` and `ES256`, Access `RS256`; a token signed with a shared
  secret is refused.
- **An audience per module**: a token is for the modules whose audience its `aud` names, `archim-<module>` unless a
  deployment configures another (`<MODULE>_AUDIENCE`). A token without the module's audience is answered `401`.
- **A stable subject**: Access knows a caller by issuer and subject (`sub`), so the subject never changes for one
  person or one machine client and is never reused.

The token's roles, groups and any `party_id` claim are not read: roles are granted in Access.

## Keycloak

### The realm

One realm for ArchIM; its issuer is `<Keycloak's public URL>/realms/<realm>`. Keycloak names the issuer after the
address a token was asked at unless its hostname is fixed, so give it its public URL (`KC_HOSTNAME`, a full URL), and
the issuer of every token is that one whichever address the client used. Where the deployments reach Keycloak at
another address than the public one (inside a cluster or a Docker network), let them fetch its keys there: the
backchannel dynamic (`KC_HOSTNAME_BACKCHANNEL_DYNAMIC=true`, so that the discovery document fetched at that address
names its keys and endpoints at it too) and `<MODULE>_DISCOVERY` set to that address, while `<MODULE>_ISSUER` stays
the public issuer. Locally, the issuer is `http://localhost:55480/realms/archim`, and the processes fetch the keys at
`http://keycloak:8080/realms/archim` ([running locally](./running-locally.md#signing-in)).

Keep the realm's default signing key (`RS256`). Allow no self registration unless anyone may ask for an account:
a person of a trusted issuer whom Access does not know yet is registered at their first `GET /access/v1/me`, awaiting
activation unless the issuer activates at once (`ACCESS_ACTIVATE_ON_SIGN_IN`,
[`access-app`](../../packages/access-app/README.md)), and holds nothing until a role is granted.

### The clients

- **A client people sign in with**, one per application: a user interface with the authorisation code flow (PKCE,
  public), or a backend for frontend (confidential). The local realm's `archim-test` is public and also allows the
  password grant, for the tests only; never enable it elsewhere. Its `archim-demo` is the demo's
  ([`demo-app`](../../demo-app/README.md)): confidential, the standard flow only, PKCE required (`S256`), the demo's
  callback as its only redirect URI and its first page as the only address to come back to after signing out
  (`post.logout.redirect.uris`).
- **A machine client**, one per system calling ArchIM on its own (an ERP): confidential, with a service account and
  the client credentials grant only (`archim-erp-example` locally). The subject of its tokens is its service
  account's id.
- **Access's directory client**, when Access administers the realm's people (invitations, disabling, credentials
  resets, `archim/access-keycloak`): confidential, a service account holding `manage-users` and `view-users` of
  `realm-management`, and `kc-admin-api` among its default client scopes (`archim-access-directory` locally).
  Without it, people are managed in Keycloak and Access refuses invitations and resets for them.

Turn off "Full scope allowed" on the clients (their dedicated client scope): their tokens then carry no realm roles,
which ArchIM does not read.

### The audiences

Each client gets an audience mapper per module it calls: `Audience` (`oidc-audience-mapper`), the module's audience as
the included custom audience, added to the access token.

```json
{
  "name": "audience archim-party",
  "protocol": "openid-connect",
  "protocolMapper": "oidc-audience-mapper",
  "config": {
    "included.custom.audience": "archim-party",
    "access.token.claim": "true",
    "id.token.claim": "false"
  }
}
```

A client calling Party only has Party's mapper (`archim-erp-example`); one calling every module has one of each
(`archim-test`, `archim-demo`). A module joining a running system needs its mapper on the clients that call it
([deploying a module](./deploying-a-module.md#its-audience-at-the-provider)).

## Registering the first callers in Access

A person or machine client signs in at Keycloak and is refused by every module until Access has an account for it,
active, holding a role. The first ones come from Access's configuration, applied when Access is installed
(`archim:access:deploy`, [deploying a module](./deploying-a-module.md#on-every-deployment)):

- `ACCESS_ISSUER`: the realm's issuer, as above;
- `ACCESS_ADMINISTRATOR`: the subject of the first administrator, the Keycloak id of a user of the realm
  (the user's ID in the administration console; anna@example.com locally);
- `ACCESS_MACHINE_CLIENTS`: the machine clients, a JSON list of
  `{"issuer": …, "subject": …, "roles": […], "party": …}`, each subject the ID of the client's service account user
  (`service-account-<client id>` among the realm's users);
- `ACCESS_KEYCLOAK_URL`, `ACCESS_KEYCLOAK_CLIENT_ID`, `ACCESS_KEYCLOAK_CLIENT_SECRET`: the directory client, when
  Access administers the realm's people.

Everyone after them is invited (`POST /access/v1/invitations`) or registered (`POST /access/v1/accounts`) through
Access's API by an account holding `access.manage_accounts`, then granted roles by one holding `access.grant`.

## Another provider

Any provider giving what is listed at the top works: the modules use Symfony's OpenID Connect token handler and no
API of the provider. Its audiences are set as the provider sets them (an API or resource per module, an audience
claim, a scope adding it). Only the directory of people is Keycloak's alone: with another provider, Access is
configured without one, and its operator invites people there.
