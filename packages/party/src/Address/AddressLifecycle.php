<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address;

use ByDomain\ArchIM\Party\Event\AddressDefinedEvent;
use ByDomain\ArchIM\Party\Event\AddressRemovedEvent;
use ByDomain\ArchIM\Party\Event\AddressUpdatedEvent;

interface AddressLifecycle
{
    public function toAddressDefinedEvent(\DateTimeImmutable $at): AddressDefinedEvent;

    public function toAddressUpdatedEvent(\DateTimeImmutable $at): AddressUpdatedEvent;

    public function toAddressRemovedEvent(\DateTimeImmutable $at): AddressRemovedEvent;
}
