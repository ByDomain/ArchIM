<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address\AddressDefiningPolicy;

use ByDomain\ArchIM\Party\Address\Address;

interface AddressDefiningPolicy
{
    /**
     * @param Address[] $addresses
     */
    public function isAddressDefinitionAllowedFor(array $addresses, Address $address): bool;
}
