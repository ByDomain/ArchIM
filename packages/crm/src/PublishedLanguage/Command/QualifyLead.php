<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Crm\PublishedLanguage\LeadId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** The lead is worth converting; qualifying it again changes nothing. */
final readonly class QualifyLead
{
    public function __construct(
        #[TargetIdentifier]
        public LeadId $leadId,
        public \DateTimeImmutable $qualifiedAt,
    ) {
        Assertion::same($qualifiedAt->getOffset(), 0, 'A lead is qualified at a moment in UTC');
    }
}
