<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Interaction;

use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;

final readonly class Participant
{
    public function __construct(
        public PartyId $party,
        public ParticipantRole $role,
    ) {}
}
