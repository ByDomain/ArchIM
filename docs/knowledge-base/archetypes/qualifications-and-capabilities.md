# Qualifications and capabilities

Qualifications, rights, certificates and licences are capabilities of a party: typed, scoped declarations of what the party is able to do, valid for a period of time, against which processes check their requirements.

## Principles

- A qualification, a certificate and a licence are modelled as a Capability of a party: a declaration of what the party is able to do — not an obligation and not a reservation.
- A capability type defines the meaning, the required operating scopes (location, time, quantity, skill level, protocol, product) and the validity. A capability that does not meet the requirements of its type cannot be created.
- A role type has requirements (`RoleRequirements`): a role can be assigned only to a party whose capabilities satisfy them.
- A process (for example an order) asks the requirements provider whether the party's capabilities satisfy the requirements of the role; the process itself does not know the details of the qualification.
- A professional licence is data with validity in time; it can expire and require renewal.
- A typical business query: all suppliers with an active capability X in location Y.
- Incremental entitlements ("who is entitled to how much") can be modelled as an account with a posting rule; a licence can also be a product with a number and a period.

## In ArchIM

**Status: implemented in part** in `packages/party/src/Capability/`: `Capability` with a `CapabilityType`, operating scopes (location, temporal, quantity, skill level, protocol, technology, product, resource) and validity, created through `CapabilityBuilder` and guarded by a `CapabilityDefiningPolicy`; `CapabilityRequirement` and `ScopeRequirement` express what a process needs.

In ArchIM capabilities describe, for example, which partner may sell which product category in which region, or which service provider is certified for which product line. Requirements of roles (`RoleRequirements`) are not implemented yet.
