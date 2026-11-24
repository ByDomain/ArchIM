# Accounting

Accounting is the archetype of value moving between accounts through balanced transactions; it records how much moved and where, not why the domain decided to move it.

## Principles

- Accounting is the archetype of value movement, not bookkeeping in the sense of a finance department.
- An account has an identifier, a balance, a semantic name and a type that is only a conventional label. An entry carries debit or credit as intent, plus metadata. The owner of an account sits one level above it.
- A transaction is a process aggregate assembled by a builder. The double-entry rule (the entries sum to zero) applies to the transaction, not to the account. Account rules are pluggable objects.
- Reads are views through a filter; off-balance accounts are used, among other things, to preview a settlement before an invoice is issued.
- Accounting is a generic upstream and accepts data, not intentions. Other modules commission concrete, clean transactions from it; a posting rule is not a billing engine.
- Many accounts are better than entry metadata for taxes and compliance.
- Product tells billing what to bill; billing tells accounting how much to post and how.
- A correction is a reversal, not a deletion; physically deleting entries is not acceptable.

## Anti-patterns

- Domain language leaking into accounting through events.

## In ArchIM

**Status: not planned.** ArchIM does not post value. If CRM ever needs balances (for example loyalty points or prepaid entitlements), they are modelled as accounts with posting rules in a separate module, not as counters on a party.
