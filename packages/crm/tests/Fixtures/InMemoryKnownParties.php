<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Fixtures;

use ByDomain\ArchIM\Crm\Interaction\KnownParties;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;

/** The parties CRM knows, for model tests. */
final class InMemoryKnownParties implements KnownParties
{
    /** @var array<string, true> */
    private array $known = [];

    public function know(PartyId ...$parties): void
    {
        foreach ($parties as $party) {
            $this->known[(string) $party] = true;
        }
    }

    public function isKnown(PartyId $party): bool
    {
        return isset($this->known[(string) $party]);
    }
}
