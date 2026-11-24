<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Event;

use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class OrganizationNameUpdated
{
    public const string NAME = 'party.organization_name_updated';

    public function __construct(
        public PartyId $partyId,
        public OrganizationName $organizationName,
        public \DateTimeImmutable $updatedAt,
    ) {}
}
