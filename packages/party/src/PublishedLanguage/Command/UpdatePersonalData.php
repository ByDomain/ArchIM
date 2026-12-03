<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage\Command;

use ArchIM\Party\Person\PersonalData;
use ArchIM\Party\PublishedLanguage\PartyId;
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
