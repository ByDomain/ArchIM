<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Lead;

use ByDomain\ArchIM\Crm\Opportunity\OpportunityPlan;
use ByDomain\ArchIM\Crm\Opportunity\OpportunityTitle;
use ByDomain\ArchIM\Crm\Opportunity\StageName;

/** The opportunity a lead opens once converted: given with the conversion, opened when the party is known. */
final readonly class ProposedOpportunity
{
    public function __construct(
        public OpportunityTitle $title,
        public StageName $stage,
        public OpportunityPlan $plan,
    ) {}
}
