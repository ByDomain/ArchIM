<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\ReadModel;

use ByDomain\ArchIM\Crm\PublishedLanguage\OpportunityId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;

/**
 * An opportunity as it is now. `title` and `nextStep` are null once the person it is with was erased. `status` is
 * `open`, `won` or `lost`; amounts are decimal strings in their currency, days are `Y-m-d`.
 */
final readonly class OpportunityRecord
{
    /** @param list<string> $interactions the interactions linked to it */
    public function __construct(
        public OpportunityId $opportunityId,
        public PartyId $party,
        public ?string $title,
        public string $stage,
        public int $probability,
        public string $expectedAmount,
        public string $expectedCurrency,
        public string $expectedCloseOn,
        public ?string $nextStep,
        public ?string $nextStepDueOn,
        public string $status,
        public ?string $actualAmount,
        public ?string $lossReason,
        public array $interactions,
    ) {}
}
