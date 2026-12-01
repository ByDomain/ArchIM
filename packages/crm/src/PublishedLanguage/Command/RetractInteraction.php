<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Crm\PublishedLanguage\InteractionId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** An interaction recorded by mistake leaves the timelines; its history stays in the event store. */
final readonly class RetractInteraction
{
    public function __construct(
        #[TargetIdentifier]
        public InteractionId $interactionId,
        public \DateTimeImmutable $retractedAt,
    ) {
        Assertion::same($retractedAt->getOffset(), 0, 'An interaction is retracted at a moment in UTC');
    }
}
