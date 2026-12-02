<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Crm\PublishedLanguage\LeadId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/**
 * The prospect's data is erased by forgetting its key (ADR 0011): for a lead not converted, whose data is in CRM only.
 * Once converted through Party, the party's data is erased in Party, which erases the lead's with it.
 */
final readonly class EraseLeadPersonalData
{
    public function __construct(
        #[TargetIdentifier]
        public LeadId $leadId,
        public \DateTimeImmutable $erasedAt,
    ) {
        Assertion::same($erasedAt->getOffset(), 0, 'A lead\'s personal data is erased at a moment in UTC');
    }
}
