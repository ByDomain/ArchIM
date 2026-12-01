<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Crm\PublishedLanguage\InteractionId;
use ByDomain\ArchIM\Crm\PublishedLanguage\OpportunityId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** An interaction with the opportunity's party is part of carrying it out; linking it again changes nothing. */
final readonly class LinkInteraction
{
    public function __construct(
        #[TargetIdentifier]
        public OpportunityId $opportunityId,
        public InteractionId $interactionId,
        public \DateTimeImmutable $linkedAt,
    ) {
        Assertion::same($linkedAt->getOffset(), 0, 'An interaction is linked at a moment in UTC');
    }
}
