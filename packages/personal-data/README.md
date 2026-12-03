# archim/personal-data

Erasure of personal data by crypto-shredding for [ArchIM](https://github.com/ByDomain/ArchIM) modules: personal data is
stored sealed with a key per party, and erased by forgetting the key, also where it cannot be deleted, such as an event
store. It knows no module.

## What it provides

- `PersonalDataSeal`: seals and opens values with the key of a party.
- `PersonalDataKeys`: the keys, created on first use and forgotten on erasure; `DbalPersonalDataKeys` keeps them in a
  table each module names in its own database, `InMemoryPersonalDataKeys` serves model tests.

## Documentation

- Decisions: [erasure of personal data by crypto-shredding][adr-0008], [personal data in CRM][adr-0011].

## License

Apache License 2.0: see the `LICENSE` file.

[adr-0008]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0008-erasure-of-personal-data-by-crypto-shredding.md
[adr-0011]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0011-personal-data-in-crm-by-crypto-shredding.md
