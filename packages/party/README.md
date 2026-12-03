# archim/party

The Party archetype of [ArchIM](https://github.com/ByDomain/ArchIM): the single source of persons and organizations, the
roles they play, how they relate to each other, how they can be reached and what they are able to do. Other modules
refer to parties by their identifier and follow Party's public events; they never keep their own master data.

## What it answers

- Who is this party, person or organization, and under which names and identifiers is it known?
- Which roles does it play, since when and until when?
- How is it related to other parties (employee of, represents, subsidiary of, customer of)?
- How can it be reached (e-mail, postal and geographic addresses, GLN), and for which use?
- What is it able or entitled to do (capabilities with operating scopes), for example who may service a product in a
  region today?

## What it provides

- Persons and organizations with names over time, roles and registered identifiers, checked by policies when they
  change; relationships between parties in roles, with a validity; addresses and capabilities per party.
- Search by name and by registered identifier, addresses by type and use, relationships of a party, each at a moment.
- Public events for every change, so that other deployments keep their own view of parties.
- Commands other deployments may send over the Distributed Bus: registering a person or an organization and adding a
  role, answered once Party's change is committed.
- Erasure of a person's personal data by crypto-shredding: the data is sealed with a key per party, and forgetting the
  key erases it everywhere it is stored, also in the event store.

## Documentation

- [Party in the target model][party]: model, read side, published language and decisions.
- [Using a module][using-a-module]: wiring, database, processes and integration.
- [`archim/party-contract`][party-contract]: the JSON Schemas of Party's messages.
- Decisions: [erasure of personal data][adr-0008], [commands over the Distributed Bus][adr-0012].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/using-a-module.md
[party]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/target-model/contexts/party.md
[party-contract]: https://github.com/ByDomain/ArchIM/tree/master/packages/party-contract
[adr-0008]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0008-erasure-of-personal-data-by-crypto-shredding.md
[adr-0012]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0012-party-accepts-commands-over-the-distributed-bus.md
