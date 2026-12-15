# archim/catalog-symfony-bundle

The Catalog module of [ArchIM](https://github.com/ByDomain/ArchIM) (`archim/catalog`) in a Symfony kernel, alone or
next to other modules and the application's own code.

## What it provides

- Catalog's services, wired from its assembly (`ArchIM\Catalog\Infrastructure\CatalogAssembly`).
- The customer's requirements of completeness per channel (`ArchIM\Catalog\Completeness\CompletenessRules`): none by
  default, written per channel in the configuration, or the application's own service as the port; not both.
- Its channels `catalog.product_events`, `catalog.product_attribution_events` and `catalog.party_events`, receiving
  Product's, Product attribution's and Party's public events over the Distributed Bus, and `catalog.housekeeping`, which
  withdraws the entries of a definition Product withdraws; its history to re-publish to a consumer deployed later, and
  its Doctrine migrations.
- Its HTTP API, `/catalog/v1`: entries under ids the client chooses (drafted, their content replaced, read, published,
  withdrawn) and their completeness in a channel, the entries of a product definition, what a channel offers in a
  locale at a moment and a search of it, the offers related to a product and the parties of a product, and the category
  tree of each channel (read and replaced whole, based on the version read) with the categories it shows at a moment.
  The definition is `api/openapi.yaml` in `archim/catalog-contract`.
- Its permissions (`catalog.view`, `catalog.edit`, `catalog.publish`, each held everywhere), checked with
  `#[IsGranted]` and given to Access as its catalogue at every deploy.

## Configuration

```yaml
archim_catalog:
    completeness:                      # what an entry needs in a channel; a channel not named needs nothing
        web:
            locales: [pl-PL, en-GB]    # a text in each
            metadata_keys: [ean]       # a value of each
            in_category: true          # a place in a category the channel shows
            party_roles: [manufacturer]   # a party linked to the product in each role
```

or, when the requirements are the application's own logic:

```yaml
archim_catalog:
    ports:
        ArchIM\Catalog\Completeness\CompletenessRules: App\Catalog\ChannelRequirements
```

```yaml
# config/routes.yaml
archim_catalog:
    resource: '@ArchIMCatalogBundle/config/routes.php'
```

Requires `archim/runtime-symfony-bundle` and `archim/security-symfony-bundle`, enabled before it, and the `api`
firewall over `/catalog/v1` with the audience `archim-catalog`, as [using a module][using-a-module] shows. Its
migrations run with `doctrine/doctrine-migrations-bundle`. Besides the consumers of the runtime and security bundles, a
deployment runs `ecotone:run catalog.product_events`, `ecotone:run catalog.product_attribution_events`,
`ecotone:run catalog.party_events` and `ecotone:run catalog.housekeeping`. A deployment made after Product, Product
attribution and Party asks each of them to re-publish its history to it (ADR 0010): without Product's, entries of
earlier definitions are refused; without the others', earlier links between products and parties and the names of
those parties are missing.

## Tests

The HTTP API's Behat scenarios (`features/`) run through a test kernel on a database of their own, emptied before every
scenario (`BEHAT_DATABASE_DSN`, by default `archim_catalog_behat` next to `DATABASE_DSN`); Product's public events are
built from its schemas' examples and received on the module's channel:

```
bin/behat -c packages/catalog-symfony-bundle/behat.dist.php --strict
```

## Documentation

- [Using a module][using-a-module]: installing a module's bundle.
- [Deploying a module][deploying-a-module]: what to run on every deployment, and once when it joins a running system.
- [Catalog][catalog]: the module's model.
- [Changing the HTTP API][http-api-changes].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/guides/using-a-module.md
[deploying-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/guides/deploying-a-module.md
[catalog]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/catalog.md
[http-api-changes]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/http-api-changes.md
