# archim/crm-symfony-bundle

The CRM module of [ArchIM](https://github.com/ByDomain/ArchIM) (`archim/crm`) in a Symfony kernel, alone or next to
other modules and the application's own code.

## What it provides

- CRM's services, wired from its assembly (`ArchIM\Crm\Infrastructure\CrmAssembly`).
- The sales pipeline (`ArchIM\Crm\Opportunity\Pipeline`): none by default, so no opportunity opens until the
  application names its own service as the port.
- CRM's own keys of personal data (`crm.personal_data_keys`, in its own table): what it seals of a party, it seals with
  them, and forgets them when Party erases the party; in a kernel next to Party, each module keeps its own keys.
- Its channels: `crm.party_events` receives Party's public events over the Distributed Bus, and `crm.party_commands`
  forwards CRM's commands to Party. Also its history to re-publish to a consumer deployed later, and its Doctrine
  migrations.
- Its HTTP API, `/crm/v1`: interactions under ids the client chooses (recorded, amended whole, retracted, read), the
  timeline of a party, and the consents of a person (given on terms, withdrawn, read whole or in force at a moment).
  The definition is `api/openapi.yaml` in `archim/crm-contract`.
- Its permissions, each held everywhere and checked with `#[IsGranted]`: `crm.view`, `crm.edit`, `crm.sell` and
  `crm.erase`. They are given to Access as its catalogue at every deploy.

## Configuration

```yaml
archim_crm:
    ports:
        ArchIM\Crm\Opportunity\Pipeline: App\Crm\SalesStages
```

```yaml
# config/routes.yaml
archim_crm:
    resource: '@ArchIMCrmBundle/config/routes.php'
```

Requires `archim/runtime-symfony-bundle` and `archim/security-symfony-bundle`, enabled before it, and the `api`
firewall over `/crm/v1` with the audience `archim-crm`, as [using a module][using-a-module] shows. Its migrations run
with `doctrine/doctrine-migrations-bundle`.

Besides the consumers of the runtime and security bundles, a deployment runs `ecotone:run crm.party_events` and
`ecotone:run crm.party_commands`. A deployment made after Party asks it to re-publish its history to it (ADR 0010).
Without that history, interactions and consents of parties registered earlier are refused.

## Tests

The HTTP API's Behat scenarios (`features/`) run through a test kernel on a database of their own, emptied before every
scenario (`BEHAT_DATABASE_DSN`, by default `archim_crm_behat` next to `DATABASE_DSN`). Party's public events are built
from its schemas' examples and received on the module's channel:

```
bin/behat -c packages/crm-symfony-bundle/behat.dist.php --strict
```

## Documentation

- [Using a module][using-a-module]: installing a module's bundle, and what to run on every deployment.
- [CRM][crm]: the module's model.
- [Changing the HTTP API][http-api-changes].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/using-a-module.md
[crm]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/crm.md
[http-api-changes]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/http-api-changes.md
