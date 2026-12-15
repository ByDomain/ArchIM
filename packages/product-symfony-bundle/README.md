# archim/product-symfony-bundle

The Product module of [ArchIM](https://github.com/ByDomain/ArchIM) (`archim/product`) in a Symfony kernel, alone or
next to other modules and the application's own code.

## What it provides

- Product's services, wired from its assembly (`ArchIM\Product\Infrastructure\ProductAssembly`).
- Product's ports with their defaults (the rules every customer needs for relationships between products, against the
  graph of Product's read models), each replaceable by the application's own service.
- Its channel `product.housekeeping`, its history to re-publish to a consumer deployed later, and its Doctrine
  migrations.
- Its HTTP API, `/product/v1`: definitions of product and package types, their drafts, published versions and
  withdrawal, and finding definitions valid at a moment; relationships between products, the graph of a definition
  (components, where-used, related products) and checking values of a product type's features. The definition is
  `api/openapi.yaml` in `archim/product-contract`; a definition travels in the shape Product publishes it in
  (`product.definitions.json`).
- Its permissions (`product.view`, `product.define`, `product.publish`, each held everywhere), checked with
  `#[IsGranted]` and given to Access as its catalogue at every deploy.

## Configuration

```yaml
archim_product:
    ports:
        ArchIM\Product\Relationship\Policy\ProductRelationshipDefiningPolicy: App\Product\RelationshipRules
```

```yaml
# config/routes.yaml
archim_product:
    resource: '@ArchIMProductBundle/config/routes.php'
```

Requires `archim/runtime-symfony-bundle` and `archim/security-symfony-bundle`, enabled before it, and the `api`
firewall over `/product/v1` with the audience `archim-product`, as [using a module][using-a-module] shows. Its
migrations run with `doctrine/doctrine-migrations-bundle`. Besides the consumers of the runtime and security bundles,
a deployment runs `ecotone:run product.housekeeping`, which ends the relationships of a withdrawn definition.

## Tests

The HTTP API's Behat scenarios (`features/`) run through a test kernel on a database of their own, emptied before every
scenario (`BEHAT_DATABASE_DSN`, by default `archim_product_behat` next to `DATABASE_DSN`):

```
bin/behat -c packages/product-symfony-bundle/behat.dist.php --strict
```

## Documentation

- [Using a module][using-a-module]: installing a module's bundle.
- [Deploying a module][deploying-a-module]: what to run on every deployment, and once when it joins a running system.
- [Product][product]: the module's model.
- [Changing the HTTP API][http-api-changes].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/guides/using-a-module.md
[deploying-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/guides/deploying-a-module.md
[product]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/product.md
[http-api-changes]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/http-api-changes.md
