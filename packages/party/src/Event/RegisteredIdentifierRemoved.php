<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Event;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class RegisteredIdentifierRemoved
{
    public const string NAME = 'party.registered_identifier_removed';

    public function __construct(
        public PartyId $partyId,
        public RegisteredIdentifier $registeredIdentifier,
        public \DateTimeImmutable $removedAt,
    ) {}
}
