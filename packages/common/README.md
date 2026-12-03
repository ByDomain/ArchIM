# archim/common

The shared kernel of [ArchIM](https://github.com/ByDomain/ArchIM): small, generic and stateless value types and Ecotone
modelling helpers that every module uses. It holds no model of its own and knows no module.

## What it provides

- Value types: `Validity` (a period, open at either end), `Quantity` and `Unit`, `Money` and `Percentage`,
  `GlobalLocationNumber`, `ZipCode`, in the namespace `ArchIM`.
- Ecotone helpers: aggregate traits with protected versioning and recorded events (`ArchIM\Modelling\Attribute`), and
  converters (`ValidityConverter`, `JsonArrayConverter` for JSON payloads received from other deployments).

## Documentation

- [Module conventions][module-conventions]: what belongs in the shared kernel and what does not.

## License

Apache License 2.0: see the `LICENSE` file.

[module-conventions]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/module-conventions.md
