<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Command;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/**
 * Erase the personal data of a person (right to erasure): its name, registered identifiers and addresses. The party,
 * its roles, relationships and capabilities stay, without anything that identifies the person.
 */
final readonly class ErasePersonalData
{
    public function __construct(
        #[TargetIdentifier]
        public PartyId $partyId,
        public \DateTimeImmutable $erasedAt,
    ) {}
}
