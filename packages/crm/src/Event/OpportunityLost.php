<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Event;

use ByDomain\ArchIM\Crm\Opportunity\LossReason;
use ByDomain\ArchIM\Crm\PublishedLanguage\OpportunityId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class OpportunityLost
{
    public const string NAME = 'crm.opportunity_lost';

    public function __construct(
        public OpportunityId $opportunityId,
        public PartyId $party,
        public LossReason $reason,
        public \DateTimeImmutable $lostAt,
    ) {}
}
