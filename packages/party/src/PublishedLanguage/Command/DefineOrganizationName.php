<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Command;

use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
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
