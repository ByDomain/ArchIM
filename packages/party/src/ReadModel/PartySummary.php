<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\ReadModel;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;

/** A search result: `name` is the person's full name or the organization's general name valid at the searched moment. */
final readonly class PartySummary
{
    /** @param list<string> $roles */
    public function __construct(
        public PartyId $partyId,
        public PartyKind $kind,
        public ?string $name,
        public array $roles,
    ) {}
}
