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
- Local time is a presentation concern: a user interface converts to the user's time zone.
- Validity periods (`packages/common/src/Validity.php`) state whether their ends are inclusive and are compared in UTC.
