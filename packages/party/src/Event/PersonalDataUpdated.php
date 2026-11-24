<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Event;

use ByDomain\ArchIM\Party\Person\PersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class PersonalDataUpdated
{
    public const string NAME = 'party.personal_data_updated';

    public function __construct(
        public PartyId $partyId,
        public PersonalData $personalData,
        public \DateTimeImmutable $updatedAt,
    ) {}
}
