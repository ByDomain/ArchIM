<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Crm\Lead\Prospect;
use ByDomain\ArchIM\Crm\PublishedLanguage\LeadId;

/** A lead is captured: a prospect not yet a party, with data of its own. */
final readonly class CaptureLead
{
    public function __construct(
        public LeadId $leadId,
        public Prospect $prospect,
        public \DateTimeImmutable $capturedAt,
    ) {
        Assertion::same($capturedAt->getOffset(), 0, 'A lead is captured at a moment in UTC');
        Assertion::false($prospect->erased, 'A lead is captured with its prospect\'s data');
    }
}
