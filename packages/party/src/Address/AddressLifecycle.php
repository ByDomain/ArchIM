<?php

declare(strict_types=1);

namespace ArchIM\Party\Address;

use ArchIM\Party\Event\AddressDefinedEvent;
use ArchIM\Party\Event\AddressRemovedEvent;
use ArchIM\Party\Event\AddressUpdatedEvent;

interface AddressLifecycle
{
    public function toAddressDefinedEvent(\DateTimeImmutable $at): AddressDefinedEvent;

    public function toAddressUpdatedEvent(\DateTimeImmutable $at): AddressUpdatedEvent;

    public function toAddressRemovedEvent(\DateTimeImmutable $at): AddressRemovedEvent;
}
