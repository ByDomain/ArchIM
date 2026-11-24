<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Event;

use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class GeoAddressRemoved implements AddressRemovedEvent
{
    public const string NAME = 'party.geo_address_removed';

    public function __construct(
        public AddressId $addressId,
        public PartyId $partyId,
        public \DateTimeImmutable $removedAt,
    ) {}

    public function partyId(): PartyId
    {
        return $this->partyId;
    }

    public function addressId(): AddressId
    {
        return $this->addressId;
    }
}
