<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Event;

use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;

interface AddressRemovedEvent
{
    public function partyId(): PartyId;

    public function addressId(): AddressId;
}
