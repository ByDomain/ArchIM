<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Command;

use ByDomain\ArchIM\Party\Person\PersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class UpdatePersonalData
{
    public function __construct(
        #[TargetIdentifier]
        public PartyId $partyId,
        public PersonalData $personalData,
        public \DateTimeImmutable $updatedAt,
    ) {}
}
