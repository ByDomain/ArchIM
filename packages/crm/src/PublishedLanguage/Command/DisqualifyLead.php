<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Crm\Lead\DisqualificationReason;
use ByDomain\ArchIM\Crm\PublishedLanguage\LeadId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** The lead is not worth converting, for a reason; disqualifying it again for the same reason changes nothing. */
final readonly class DisqualifyLead
{
    public function __construct(
        #[TargetIdentifier]
        public LeadId $leadId,
        public DisqualificationReason $reason,
        public \DateTimeImmutable $disqualifiedAt,
    ) {
        Assertion::same($disqualifiedAt->getOffset(), 0, 'A lead is disqualified at a moment in UTC');
    }
}
