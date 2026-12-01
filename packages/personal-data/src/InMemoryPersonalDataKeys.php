<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\PersonalData;

/** Keys in memory, for the model tests of a module. */
final class InMemoryPersonalDataKeys implements PersonalDataKeys
{
    /** @var array<string, string> */
    public array $keys = [];

    public function keyOf(string|\Stringable $partyId): ?string
    {
        return $this->keys[(string) $partyId] ?? null;
    }

    public function keyFor(string|\Stringable $partyId): string
    {
        return $this->keys[(string) $partyId] ??= sodium_crypto_secretbox_keygen();
    }

    public function forget(string|\Stringable $partyId): void
    {
        unset($this->keys[(string) $partyId]);
    }
}
