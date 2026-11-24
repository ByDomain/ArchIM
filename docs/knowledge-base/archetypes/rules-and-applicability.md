# Rules, applicability and scoring

A rule is a named, composable predicate evaluated against a context; which rules apply, and with which parameters, is configuration held as data, while the logic of each rule stays in code.

## Principles

- Many problems separate three zones of logic: the stable part, the closure (the variable piece of logic), and the choice of which closure applies.
- A modifier (for example a discount) consists of a predicate, an applicator and a guard.
- Rule configuration lives in storage as data; scripts containing logic are not kept in storage.
- Applicability is expressed by a context (an open record of parameters) and composable constraints with `isSatisfiedBy` and and/or/not. Rules that belong to a definition go into the definition; rules of the sales context go into the catalogue.
- Each constraint decides its own applicability.
- Rules are loaded from configuration and versioned ("version 2 from 1 November"). The evolutionary path: first rules in code, then parameters from storage.
- Scoring is an expression tree separated from an interchangeable algebra (points, fuzzy logic, a result with a list of reasons). The rule core is reusable; domains are plugins.
- Data is dumb but stable; rules are smart but changing.

## In ArchIM

**Status: implemented in part** in `packages/product/src/Applicability/`: an `ApplicabilityContext` (open record of parameters) and composable `ApplicabilityConstraint`s (`Equals`, `In`, `GreaterThan`, `LessThan`, `Between`, `And`, `Or`, `Not`, `AlwaysTrue`), built from configuration by `ProductTypeFactory/ApplicabilityConstraintFactory.php`. Package selection rules (`Package/SelectionRule.php` and its subclasses) are a second instance of the same idea.

Target: the same constraint vocabulary decides catalog applicability (channel, market, audience, validity) in [Catalog](../target-model/contexts/catalog.md). If more modules need it, it moves to a small generic package rather than being copied.
