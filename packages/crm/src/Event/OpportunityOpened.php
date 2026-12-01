<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Event;

use ByDomain\ArchIM\Crm\Opportunity\OpportunityPlan;
use ByDomain\ArchIM\Crm\Opportunity\OpportunityTitle;
use ByDomain\ArchIM\Crm\Opportunity\PipelineStage;
use ByDomain\ArchIM\Crm\PublishedLanguage\OpportunityId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class OpportunityOpened
{
    public const string NAME = 'crm.opportunity_opened';

    public function __construct(
        public OpportunityId $opportunityId,
        public PartyId $party,
        public OpportunityTitle $title,
        public PipelineStage $stage,
        public OpportunityPlan $plan,
        public \DateTimeImmutable $openedAt,
    ) {}
}
