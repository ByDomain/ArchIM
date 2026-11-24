# Hidden subdomains

Subdomains are discovered, not invented; an undiscovered subdomain still exists in the code as magic statuses, special-case `if`s and tangled messages.

## Principles

- Subdomains are discovered, not invented. An undiscovered subdomain exists in the code anyway — as magic statuses, `if`s for special cases and a tangle of messages.
- A special case reveals a hidden mapping model. It is detected by narrating backwards and by asking whether the case is a special case of something more general.
- Treat every rule coming from different stakeholders as a special case, at least as a working hypothesis.
- "Everything affects everything" points to a missed intermediate domain (e.g. scoring).

## Signals

- Flags that switch rules on and off — go back to analysis.
- An `if` that decides about the next `if`.
- Constantly adding parameters and `if`s for every new requirement — a specialised model where each rule was copied 1:1 into code.
- A "special case" field or flag plus an `if` for a new algorithm — it works but mixes concepts; acceptable only as a deliberately named cost when time is the main driver.

## In ArchIM

- Typical hidden subdomains in PIM and CRM: data quality and completeness rules per channel, duplicate detection and merging of parties, consent management, customer segmentation, and the mapping of product attributes to a channel's taxonomy. Watch for flags and channel-specific `if`s as their signal.
