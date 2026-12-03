<?php

declare(strict_types=1);

namespace ArchIM\Party\Event;

use ArchIM\Party\Address\Address;
use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\PartyId;

interface AddressUpdatedEvent
{
    public function partyId(): PartyId;

    public function addressId(): AddressId;

    public function address(): Address;
}
