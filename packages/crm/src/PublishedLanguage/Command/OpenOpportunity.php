<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Crm\Opportunity\OpportunityPlan;
use ByDomain\ArchIM\Crm\Opportunity\OpportunityTitle;
use ByDomain\ArchIM\Crm\Opportunity\StageName;
use ByDomain\ArchIM\Crm\PublishedLanguage\OpportunityId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;

/** An opportunity with the party `party`, in the open stage `stage`, with its first plan. */
final readonly class OpenOpportunity
{
    public function __construct(
        public OpportunityId $opportunityId,
        public PartyId $party,
        public OpportunityTitle $title,
        public StageName $stage,
        public OpportunityPlan $plan,
        public \DateTimeImmutable $openedAt,
    ) {
        Assertion::same($openedAt->getOffset(), 0, 'An opportunity is opened at a moment in UTC');
    }
}
