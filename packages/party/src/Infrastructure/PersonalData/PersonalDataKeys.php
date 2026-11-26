<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\PersonalData;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;

/**
 * The keys that seal data which may be personal in the event store, one per party (organizations included, their key is
 * never forgotten). Forgetting a person's key erases the personal data from every stored event at once
 * (crypto-shredding, ADR 0008).
 */
interface PersonalDataKeys
{
    /** The party's key, or null when it has none: nothing of it was sealed yet, or its personal data was erased. */
    public function keyOf(PartyId $partyId): ?string;

    /** The party's key, created when it has none yet (again after an erasure). */
    public function keyFor(PartyId $partyId): string;

    public function forget(PartyId $partyId): void;
}
