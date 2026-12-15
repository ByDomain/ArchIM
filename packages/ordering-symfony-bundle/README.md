# archim/ordering-symfony-bundle

The Ordering module of [ArchIM](https://github.com/ByDomain/ArchIM) (`archim/ordering`) in a Symfony kernel, alone or
next to other modules and the application's own code.

## What it provides

- Ordering's services, wired from its assembly (`ArchIM\Ordering\Infrastructure\OrderingAssembly`).
- Its ports, each the module's default unless the application names its own service:
  - the fulfillers of processes in this deployment (`ArchIM\Ordering\Fulfillment\OrderServicesLocator`); by default
    none, so every process is fulfilled in another deployment, which learns of its orders from Ordering's public
    events;
  - the role policies of processes (`ArchIM\Ordering\RoleValidation\RoleValidationPolicyLocator`); by default every
    role is allowed.
- Its channel `ordering.replies`, behind the kernel's outbox: the replies to orderers, sent once an order reached its
  final state. Also the receiver of the fulfillers' progress reports over the Distributed Bus
  (`ordering.update_fulfillment_state`) and its Doctrine migrations. It re-publishes no history: its public events start
  work in other modules, and a consumer deployed later gets none of the earlier ones (ADR 0010).
- Its HTTP API, `/ordering/v1`:
  - orders under ids the client chooses: placed as drafts with their parties and first lines, read, found by a party,
    its role, their process and status, confirmed and cancelled;
  - their lines under ids the client chooses: added to a draft, read, removed from a draft or, with a reason, from a
    confirmed order.

  How a fulfillment goes is reported over the Distributed Bus, not over the API. The definition is `api/openapi.yaml`
  in `archim/ordering-contract`.
- Its permissions, each held everywhere and checked with `#[IsGranted]`: `ordering.view` and `ordering.order`. They are
  given to Access as its catalogue at every deploy.

## Configuration

```yaml
archim_ordering:
    ports:                             # service id of a port => the application's service implementing it
        ArchIM\Ordering\Fulfillment\OrderServicesLocator: App\Ordering\Fulfillers
        ArchIM\Ordering\RoleValidation\RoleValidationPolicyLocator: App\Ordering\RolePolicies
```

```yaml
# config/routes.yaml
archim_ordering:
    resource: '@ArchIMOrderingBundle/config/routes.php'
```

Requires `archim/runtime-symfony-bundle` and `archim/security-symfony-bundle`, enabled before it, and the `api`
firewall over `/ordering/v1` with the audience `archim-ordering`, as [using a module][using-a-module] shows. Its
migrations run with `doctrine/doctrine-migrations-bundle`.

Besides the consumers of the runtime and security bundles, a deployment runs `ecotone:run ordering.replies`. A
fulfiller in another deployment reports to the service Ordering runs at: `ordering`, unless the kernel runs it under
its own name.

## Tests

The HTTP API's Behat scenarios (`features/`) run through a test kernel on a database of their own, emptied before every
scenario (`BEHAT_DATABASE_DSN`, by default `archim_ordering_behat` next to `DATABASE_DSN`). The fulfiller's reports,
checked against Ordering's schema of the command, are handed to Ordering as the Distributed Bus delivers them:

```
bin/behat -c packages/ordering-symfony-bundle/behat.dist.php --strict
```

## Documentation

- [Using a module][using-a-module]: installing a module's bundle.
- [Deploying a module][deploying-a-module]: what to run on every deployment, and once when it joins a running system.
- [Ordering][ordering]: the module's model.
- [Changing the HTTP API][http-api-changes].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/guides/using-a-module.md
[deploying-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/guides/deploying-a-module.md
[ordering]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/ordering.md
[http-api-changes]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/http-api-changes.md
