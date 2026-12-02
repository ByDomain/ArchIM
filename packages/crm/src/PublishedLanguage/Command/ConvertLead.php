<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Crm\Lead\ProposedOpportunity;
use ByDomain\ArchIM\Crm\PublishedLanguage\LeadId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/**
 * The qualified lead becomes a party: Party is asked to register its prospect under `LeadId::partyItBecomes()`, and once
 * it answers the opportunity is opened under `LeadId::opportunityItOpens()`.
 */
final readonly class ConvertLead
{
    public function __construct(
        #[TargetIdentifier]
        public LeadId $leadId,
        public ProposedOpportunity $opportunity,
        public \DateTimeImmutable $convertedAt,
    ) {
        Assertion::same($convertedAt->getOffset(), 0, 'A lead is converted at a moment in UTC');
    }
}
