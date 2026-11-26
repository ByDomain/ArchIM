<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Fixture;

use ByDomain\ArchIM\Party\Infrastructure\PersonalData\PersonalDataKeys;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;

final class InMemoryPersonalDataKeys implements PersonalDataKeys
{
    /** @var array<string, string> */
    public array $keys = [];

    public function keyOf(PartyId $partyId): ?string
    {
        return $this->keys[(string) $partyId] ?? null;
    }

    public function keyFor(PartyId $partyId): string
    {
        return $this->keys[(string) $partyId] ??= sodium_crypto_secretbox_keygen();
    }

    public function forget(PartyId $partyId): void
    {
        unset($this->keys[(string) $partyId]);
    }
}
