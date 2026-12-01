<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Event;

use ByDomain\ArchIM\Crm\PublishedLanguage\OpportunityId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Quantity\Money\Money;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class OpportunityWon
{
    public const string NAME = 'crm.opportunity_won';

    public function __construct(
        public OpportunityId $opportunityId,
        public PartyId $party,
        public Money $actualValue,
        public \DateTimeImmutable $wonAt,
    ) {}
}
