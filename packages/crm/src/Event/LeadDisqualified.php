<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Event;

use ByDomain\ArchIM\Crm\Lead\DisqualificationReason;
use ByDomain\ArchIM\Crm\PublishedLanguage\LeadId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class LeadDisqualified
{
    public const string NAME = 'crm.lead_disqualified';

    public function __construct(
        public LeadId $leadId,
        public DisqualificationReason $reason,
        public \DateTimeImmutable $disqualifiedAt,
    ) {}
}
