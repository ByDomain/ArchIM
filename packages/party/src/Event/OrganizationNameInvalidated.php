<?php

declare(strict_types=1);

namespace ArchIM\Party\Event;

use ArchIM\Party\Organization\OrganizationName;
use ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
class OrganizationNameInvalidated
{
    public const string NAME = 'party.organization_name_invalidated';

    public function __construct(
        public PartyId $partyId,
        public OrganizationName $organizationName,
        public \DateTimeImmutable $invalidatedAt,
    ) {}
}
