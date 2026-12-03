<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage\Command;

use ArchIM\Party\Organization\OrganizationNameUse;
use ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class InvalidateOrganizationName
{
    public function __construct(
        #[TargetIdentifier]
        public PartyId $partyId,
        public OrganizationNameUse $use,
        public \DateTimeImmutable $validTo,
        public \DateTimeImmutable $invalidatedAt,
    ) {}
}
