# archim/product-attribution-symfony-bundle

The Product attribution module of [ArchIM](https://github.com/ByDomain/ArchIM) (`archim/product-attribution`) in a
Symfony kernel, alone or next to other modules and the application's own code.

## What it provides

- Product attribution's services, wired from its assembly
  (`ArchIM\ProductAttribution\Infrastructure\ProductAttributionAssembly`).
- Its ports with their defaults (the rules every customer needs for links between products and parties, against its
  read models), each replaceable by the application's own service.
- Its channels `product_attribution.product_events` and `product_attribution.party_events`, receiving Product's and
  Party's public events over the Distributed Bus; its history to re-publish to a consumer deployed later, and its
  Doctrine migrations.
- Its HTTP API, `/product-attribution/v1`: links between products and the parties behind them (added under an id the
  client chooses, read, ended), the parties of a product, the parties behind the components of an assembly and the
  products of a party, at a moment. The definition is `api/openapi.yaml` in `archim/product-attribution-contract`.
- Its permissions (`product-attribution.view`, `product-attribution.link`, each held everywhere), checked with
  `#[IsGranted]` and given to Access as its catalogue at every deploy.

## Configuration

```yaml
archim_product_attribution:
    ports:
        ArchIM\ProductAttribution\Policy\ProductPartyLinkDefiningPolicy: App\Attribution\LinkRules
```

```yaml
# config/routes.yaml
archim_product_attribution:
    resource: '@ArchIMProductAttributionBundle/config/routes.php'
```

Requires `archim/runtime-symfony-bundle` and `archim/security-symfony-bundle`, enabled before it, and the `api`
firewall over `/product-attribution/v1` with the audience `archim-product-attribution`, as [using a
module][using-a-module] shows. Its migrations run with `doctrine/doctrine-migrations-bundle`. Besides the consumers of
the runtime and security bundles, a deployment runs `ecotone:run product_attribution.product_events` and
`ecotone:run product_attribution.party_events`, which record what Product and Party publish. A deployment made after
Product and Party asks them to re-publish their history to it (ADR 0010), or links to earlier products and parties are
refused.

## Tests

The HTTP API's Behat scenarios (`features/`) run through a test kernel on a database of their own, emptied before every
scenario (`BEHAT_DATABASE_DSN`, by default `archim_product_attribution_behat` next to `DATABASE_DSN`); Party's and
Product's public events are built from their schemas' examples and received on the module's channels:

```
bin/behat -c packages/product-attribution-symfony-bundle/behat.dist.php --strict
```

## Documentation

- [Using a module][using-a-module]: installing a module's bundle.
- [Deploying a module][deploying-a-module]: what to run on every deployment, and once when it joins a running system.
- [Product attribution][product-attribution]: the module's model.
- [Changing the HTTP API][http-api-changes].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/guides/using-a-module.md
[deploying-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/guides/deploying-a-module.md
[product-attribution]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/product-attribution.md
[http-api-changes]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/http-api-changes.md
