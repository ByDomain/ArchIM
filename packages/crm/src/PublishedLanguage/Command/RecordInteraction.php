<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\Command;

use ByDomain\ArchIM\Crm\Interaction\InteractionContent;
use ByDomain\ArchIM\Crm\PublishedLanguage\InteractionId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;

/** An interaction about `about`, on its timeline and on the timelines of its participants. */
final readonly class RecordInteraction
{
    public function __construct(
        public InteractionId $interactionId,
        public PartyId $about,
        public InteractionContent $content,
        public \DateTimeImmutable $recordedAt,
    ) {}
}
