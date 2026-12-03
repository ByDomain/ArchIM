# archim/ordering

The Ordering archetype of [ArchIM](https://github.com/ByDomain/ArchIM): it turns an intent into a fulfillment request
and coordinates it, but does not perform it. An order line points at a product, a quantity, the specification the
orderer chose and the price the orderer computed.

## What it answers

- What is the state of the order and of its lines?
- Who takes part in the order, and in which role?
- Which process fulfils it, and how did it end: fulfilled, cancelled or failed?

## What it provides

- Orders with their whole history: lines added to a draft, removed with a reason once confirmed, confirmed, cancelled.
- Fulfillment by process: a fulfiller in the same application is called on confirmation and cancellation; a fulfiller in
  another deployment follows Ordering's public events and reports its progress with a command over the Distributed Bus.
- Participants in roles, validated per process.
- A reply to the orderer when the order reaches its final state, also across deployments.
- Read models of orders, and public events of confirmed and cancelled orders and of lines removed from a confirmed one.

## Documentation

- [Ordering in the target model][ordering]: model, published language and decisions.
- [Using a module][using-a-module]: wiring, database, processes and integration.
- [`archim/ordering-contract`][ordering-contract]: the JSON Schemas of Ordering's messages.
- Decision: [ordering across deployments][adr-0006].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/using-a-module.md
[ordering]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/ordering.md
[ordering-contract]: https://github.com/ByDomain/ArchIM/tree/master/packages/ordering-contract
[adr-0006]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0006-ordering-across-deployments.md
