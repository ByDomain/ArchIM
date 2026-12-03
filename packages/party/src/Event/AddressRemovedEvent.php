<?php

declare(strict_types=1);

namespace ArchIM\Party\Event;

use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\PartyId;

interface AddressRemovedEvent
{
    public function partyId(): PartyId;

    public function addressId(): AddressId;
}
