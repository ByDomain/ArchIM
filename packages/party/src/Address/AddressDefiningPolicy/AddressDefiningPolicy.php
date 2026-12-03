<?php

declare(strict_types=1);

namespace ArchIM\Party\Address\AddressDefiningPolicy;

use ArchIM\Party\Address\Address;

interface AddressDefiningPolicy
{
    /**
     * @param Address[] $addresses
     */
    public function isAddressDefinitionAllowedFor(array $addresses, Address $address): bool;
}
