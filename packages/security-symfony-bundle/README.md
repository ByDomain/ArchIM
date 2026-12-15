# archim/security-symfony-bundle

What authorises the HTTP API of an [ArchIM](https://github.com/ByDomain/ArchIM) module in a Symfony kernel, once per
kernel whatever modules it runs. A module's bundle (`archim/<module>-symfony-bundle`) requires it; Access is reached
only through its public events and its Distributed Bus command, wherever it is deployed.

## What it provides

- The kernel's projection of Access's public events: the accounts (status, party), the grants (a role, everywhere or
  on one resource) and the roles' permissions, in `security_accounts`, `security_grants` and `security_roles`, created
  by the bundle's own Doctrine migration. The events arrive over the Distributed Bus, deduplicated, and are projected
  on the DBAL channel `security.access_events`; each fact keeps the version of the event that set it, so events
  arriving out of order (a retry, a re-publication) leave Access's state.
- `Users`, the user provider of the API firewall: the caller (`Caller`) from the token's `iss` and `sub`, its account
  derived as Access derives it, with the party it acts for and the permissions it holds. The `party_id` and roles
  claims are not read.
- `PermissionVoter`: a module's permission (`#[IsGranted('party.view')]`), held everywhere or, with a
  `SecuredResource` as the subject, on that resource. A module's own voters add the rules that follow from its data.
- `ApiFirewall`: the firewall's answers as `application/problem+json`: `401` without a valid token (with the `Bearer`
  challenge), `403` with `account-not-known` for an account not projected yet, `403` for anything else refused.
- `archim:security:publish-catalogues`: a step of every deploy, putting the catalogue of each module of the kernel
  (`PermissionCatalogue`, autoconfigured) in the kernel's outbox of catalogues (the DBAL channel `security.catalogues`),
  from which it is forwarded to Access as `access.replace_permission_catalogue` once Access can be reached: retried
  every 30 seconds, never dead-lettered, so a module may be deployed before Access.

## Configuration

The application configures the firewall over each module's prefix:

```yaml
security:
    providers:
        archim: { id: ArchIM\SecuritySymfonyBundle\User\Users }
    firewalls:
        api:
            pattern: ^/party/v1/
            stateless: true
            provider: archim
            entry_point: ArchIM\SecuritySymfonyBundle\Http\ApiFirewall
            access_denied_handler: ArchIM\SecuritySymfonyBundle\Http\ApiFirewall
            access_token:
                token_handler:
                    oidc:
                        discovery: { base_uri: '%env(OIDC_ISSUER)%', cache: { id: cache.app } }
                        issuers: ['%env(OIDC_ISSUER)%']
                        audience: archim-party
                        algorithms: [RS256, ES256]
                failure_handler: ArchIM\SecuritySymfonyBundle\Http\ApiFirewall
    access_decision_manager: { strategy: unanimous }
    access_control:
        - { path: ^/party/v1/, roles: IS_AUTHENTICATED }
```

On every deploy, after the migrations: `bin/console archim:security:publish-catalogues`. The kernel runs two consumers
of the bundle's channels: `bin/console ecotone:run security.access_events` (Access's events) and
`bin/console ecotone:run security.catalogues` (the forwarder of the catalogues). Access reached at another address
than `access` is named in `archim_runtime.module_addresses`.

Requires `ArchIMRuntimeBundle`, `SecurityBundle`, `DoctrineBundle` and `EcotoneSymfonyBundle` in the kernel, and
`DoctrineMigrationsBundle` for the migration. Symfony 7.4 or 8.

## Documentation

- [Using a module][using-a-module]: installing a module's bundle.
- [Deploying a module][deploying-a-module]: what to run on every deployment, and once when it joins a running system.
- Decisions: [authentication with Symfony Security][adr-0007], [Access][adr-0017], [Symfony bundles between the
  modules and their runtime packages][adr-0024], [one projection of Access per kernel][adr-0027].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/guides/using-a-module.md
[deploying-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/guides/deploying-a-module.md
[adr-0007]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0007-authentication-with-symfony-security.md
[adr-0017]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0017-access-module.md
[adr-0024]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0024-symfony-bundles-between-modules-and-runtime-packages.md
[adr-0027]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0027-one-projection-of-access-per-kernel.md
