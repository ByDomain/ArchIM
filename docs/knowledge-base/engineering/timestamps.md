# Timestamps and time zones

Rules for date-times, so that no module ever stores or exchanges a time with an implicit time zone.

## Rules

- PHP runs with `date.timezone = UTC` in every environment, including tests.
- The database session time zone is UTC. New columns holding a moment in time are `timestamptz`; a column holding a
  calendar date without time (for example a validity start day) is `date`.
- Code gets "now" from an injected clock (Ecotone's `EcotoneClockInterface` or `Psr\Clock\ClockInterface`), never
  from `new \DateTimeImmutable()`; always `DateTimeImmutable`.
- Moments exchanged between modules (public event payloads, headers such as `public.occurredAt`, HTTP APIs) are
  ISO 8601 with an explicit offset (`DATE_ATOM`), in UTC.
- Inside a module, moments are in UTC as well: commands, queries, private events and read models hold
  `DateTimeImmutable` in UTC. A moment given with another offset is converted to UTC where it enters the module (HTTP
  controller, handler of another module's public event, command or query), so that stored events and read models never
  mix offsets.
- Local time is a presentation concern: a user interface converts to the user's time zone.
- Validity periods (`packages/common/src/Validity.php`) state whether their ends are inclusive and are compared in UTC.
  `Validity` includes both ends, as do every module's read models (`valid_to >= :at`): a fact valid until a moment is
  still valid at it, and two periods touching at an instant overlap. A succession of versions, where the
  next one starts where the previous one ends, has an exclusive end instead, so that exactly one version is valid at
  any moment: Product's definition versions are valid from `validFrom` until the next version's `validFrom` or the
  withdrawal, exclusive (`valid_to > :at`, [ADR 0009](../../adr/0009-event-sourced-product-definitions-with-immutable-versions.md)).
  Public events and schemas say which one applies.
