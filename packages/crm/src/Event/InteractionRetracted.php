<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Event;

use ByDomain\ArchIM\Crm\PublishedLanguage\InteractionId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class InteractionRetracted
{
    public const string NAME = 'crm.interaction_retracted';

    public function __construct(
        public InteractionId $interactionId,
        public PartyId $about,
        public \DateTimeImmutable $retractedAt,
    ) {}
}
