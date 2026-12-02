<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Event;

use ByDomain\ArchIM\Crm\PublishedLanguage\OpportunityId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

/** Party refused to give the party of the won opportunity the role of a client, for `reason`. */
#[NamedEvent(self::NAME)]
final readonly class OpportunityClientRoleRefused
{
    public const string NAME = 'crm.opportunity_client_role_refused';

    public function __construct(
        public OpportunityId $opportunityId,
        public PartyId $party,
        public string $reason,
    ) {}
}
