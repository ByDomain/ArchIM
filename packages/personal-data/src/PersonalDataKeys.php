<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\PersonalData;

/**
 * The keys that seal data which may be personal in a module's event store, one per party (organizations included, their
 * key is never forgotten). Forgetting a person's key erases the personal data from every stored event of the module at
 * once (crypto-shredding, ADR 0008 and ADR 0011). Each module keeps its own keys.
 */
interface PersonalDataKeys
{
    /** The party's key, or null when it has none: nothing of it was sealed yet, or its personal data was erased. */
    public function keyOf(string|\Stringable $partyId): ?string;

    /** The party's key, created when it has none yet (again after an erasure). */
    public function keyFor(string|\Stringable $partyId): string;

    public function forget(string|\Stringable $partyId): void;
}
