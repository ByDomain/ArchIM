# Pricing

Pricing turns parameters (quantity, time, context) into money through pure calculators, and gives the result business meaning through named, versioned components that produce a breakdown.

## Principles

- A calculator is pure mathematics. Semantics come from the component layer: a component is a business-named part of a price, bound to a calculator, possibly depending on other components. The result is a breakdown.
- The foundations are money, ranges and calculators (fixed, step, discrete, linear, composite). The interpretation of a price (total, unit, marginal) is configuration.
- Pricing is fully responsible for arithmetic, rounding and consistency; clients do not compute anything on their own.
- A component has a stable identity and immutable versions with a validity period; time selects the version.
- Pricing has three orthogonal axes: calculator (how), applicability (whether), validity (when). Price rules do not replace the mathematics; they lift business policy out of it.
- Billing does not replace pricing, it orchestrates it. Pricing knows where a value came from; Accounting knows where to post it. Pricing does not know the chart of accounts.
- Pricing is an upstream module, not a library (a library is a shared kernel without history).
- Keeping the price on the product is an acceptable, deliberate simplification when variability is low; with dynamic prices the product holds component identifiers instead.

## In ArchIM

**Status: planned as a later module.** In PIM, list prices are often kept next to products; the archetype recommends keeping the price on the product only when variability is low. Catalog entries reference price components instead of holding money amounts once a Pricing module exists. See the [roadmap](../target-model/roadmap.md).
