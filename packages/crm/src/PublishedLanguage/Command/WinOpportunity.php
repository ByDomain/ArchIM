<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Crm\PublishedLanguage\OpportunityId;
use ByDomain\ArchIM\Quantity\Money\Money;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** The opportunity is won, for `actualValue`. Final; winning it again for the same value changes nothing. */
final readonly class WinOpportunity
{
    public function __construct(
        #[TargetIdentifier]
        public OpportunityId $opportunityId,
        public Money $actualValue,
        public \DateTimeImmutable $wonAt,
    ) {
        Assertion::same($wonAt->getOffset(), 0, 'An opportunity is won at a moment in UTC');
    }
}
