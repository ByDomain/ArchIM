# Open questions

Points where the general modeling guidelines do not give a single answer, and how ArchIM resolves them (or that it has not decided yet).

## Questions

- **Party state as a role.** The general rule says state data is a different category than roles, but it does not settle how to express state in Party. `packages/party` models `Active`, `Suspended` and `Removed` as role values; removal is a soft state that can be undone, and the history of granting and revoking lives in event sourcing. Revisit when roles move to a role-type catalogue. See [party](../target-model/contexts/party.md) and [the Party archetype](../archetypes/party.md).
- **Authentication.** General knowledge only gives premises (an account is not a customer, authentication sits outside the Party aggregate, Party is the authorisation layer). Decided: an external OpenID Connect provider, tokens validated by every module with Symfony Security ([ADR 0007](../../adr/0007-authentication-with-symfony-security.md)). See [identity and access](../target-model/contexts/identity-and-access.md) and [accounts and access](../archetypes/accounts-and-access.md).
- **Rules in code or in data.** There is no single answer: package rules are sometimes better in code, pricing and discount rules in configuration; the recommended path is evolutionary (code first, then parameters from the database). In ArchIM product type definitions and catalog applicability rules are data, so a new offer does not need a deployment. See [09-deep-model-metamodel-policies.md](09-deep-model-metamodel-policies.md) and [rules and applicability](../archetypes/rules-and-applicability.md).
- **Event sourcing as history.** It is a correct but "technical" way to keep history — it does not replace a model of intent history (versions, corrections as entries). See [13-history-versioning-auditability.md](13-history-versioning-auditability.md).
- **Is the end of a validity inclusive?** Decided: yes. A fact valid until a moment is still valid at it, as one
  valid until 2026-10-11 is still valid that day; `Validity` and every `validAt` condition include both ends. Party's
  HTTP API had read an organization's name ended at a moment as no longer its name at it (part 2a), and
  `Validity::overlaps()` took periods touching at an instant as apart; both follow the rule now. A succession of
  versions keeps its exclusive end, where the next version's start is the previous one's end. See
  [timestamps](../engineering/timestamps.md).
- **Event sourcing and erasure of personal data.** Party and CRM hold personal data in event streams, which are append-only. Decided for Party: crypto-shredding, a key per party sealing the data that may be personal inside stored events, forgotten on a person's erasure ([ADR 0008](../../adr/0008-erasure-of-personal-data-by-crypto-shredding.md)); CRM follows when it is built. See [party](../target-model/contexts/party.md).
