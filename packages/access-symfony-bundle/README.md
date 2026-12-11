# archim/access-symfony-bundle

The Access module of [ArchIM](https://github.com/ByDomain/ArchIM) (`archim/access`) in a Symfony kernel, alone or next
to other modules and the application's own code.

## What it provides

- Access's services, wired from its assembly (`ArchIM\Access\Infrastructure\AccessAssembly`).
- Access's ports with their defaults (references read from the kernel's database; no provider directory), each
  replaceable by the application's own service.
- The issuers it trusts, from its configuration: by default none, so nobody is registered until the application names
  its issuers.
- Its channels (`access.party_events`, `access.provider_directory`), its history to re-publish to a consumer deployed
  later, and its Doctrine migrations.
- Its HTTP API, `/access/v1`: `GET /access/v1/me`, the caller's account, registered at its first sign-in. The
  definition is `api/openapi.yaml` in `archim/access-contract`.

## Configuration

```yaml
archim_access:
    trusted_issuers:          # values may come from the environment: the container may be compiled elsewhere
        - { issuer: '%env(ACCESS_ISSUER)%', activate_on_sign_in: false }
    ports:
        ArchIM\Access\ProviderDirectory\ProviderDirectories: App\Access\Directories
```

```yaml
# config/routes.yaml
archim_access:
    resource: '@ArchIMAccessBundle/config/routes.php'
```

The access token of `GET /access/v1/me` is validated by the application's firewall, with Symfony Security's
`access_token` authenticator and its `oidc` handler; `InvalidAccessToken` answers a token it refuses as
`application/problem+json`. A request without a token never registers anybody.

```yaml
# config/packages/security.yaml
security:
    firewalls:
        access_me:
            pattern: ^/access/v1/me$
            stateless: true
            access_token:
                token_handler:
                    oidc:
                        audience: archim-access
                        issuers: ['%env(ACCESS_ISSUER)%']
                        algorithms: [RS256]
                        discovery:
                            base_uri: ['%env(ACCESS_ISSUER)%/']
                failure_handler: ArchIM\AccessSymfonyBundle\Security\InvalidAccessToken
```

One audience as a string and the issuers named, as above, is the form security-bundle 7.4 takes as well as 8.x. The
firewall needs `symfony/security-bundle`, `symfony/http-client` (discovery) and `web-token/jwt-library`. Requires
`archim/runtime-symfony-bundle`, enabled before it. Its migrations run with `doctrine/doctrine-migrations-bundle`.

## Tests

The HTTP API's Behat scenarios (`features/`) run through a test kernel on a database of their own, emptied before every
scenario (`BEHAT_DATABASE_DSN`, by default `archim_access_behat` next to `DATABASE_DSN`), with tokens signed by the test
issuer of `archim/testing`:

```
bin/behat -c packages/access-symfony-bundle/behat.dist.php --strict
```

## Documentation

- [Using a module][using-a-module]: installing a module's bundle, and what to run on every deployment.
- [Identity and access][access]: the module's model.
- [Changing the HTTP API][http-api-changes].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/using-a-module.md
[access]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/identity-and-access.md
[http-api-changes]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/http-api-changes.md
