<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Event;

use ByDomain\ArchIM\Crm\PublishedLanguage\LeadId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The key of `prospectId` is forgotten: the prospect reads as erased. */
#[NamedEvent(self::NAME)]
final readonly class LeadPersonalDataErased
{
    public const string NAME = 'crm.lead_personal_data_erased';

    public function __construct(
        public LeadId $leadId,
        public PartyId $prospectId,
        public \DateTimeImmutable $erasedAt,
    ) {}
}
