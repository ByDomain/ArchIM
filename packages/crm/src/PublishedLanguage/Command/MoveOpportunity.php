<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Crm\Opportunity\StageName;
use ByDomain\ArchIM\Crm\PublishedLanguage\OpportunityId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** The opportunity moves to another open stage of the pipeline; moving it to the stage it is in changes nothing. */
final readonly class MoveOpportunity
{
    public function __construct(
        #[TargetIdentifier]
        public OpportunityId $opportunityId,
        public StageName $stage,
        public \DateTimeImmutable $movedAt,
    ) {
        Assertion::same($movedAt->getOffset(), 0, 'An opportunity is moved at a moment in UTC');
    }
}
