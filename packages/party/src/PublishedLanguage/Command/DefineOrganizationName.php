<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage\Command;

use ArchIM\Party\Organization\OrganizationName;
use ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class DefineOrganizationName
{
    public function __construct(
        #[TargetIdentifier]
        public PartyId $partyId,
        public OrganizationName $organizationName,
        public \DateTimeImmutable $definedAt,
    ) {}
}
