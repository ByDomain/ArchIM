<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address\AddressDefiningPolicy;

use ByDomain\ArchIM\Party\Address\Address;

final class AlwaysAllowAddressDefiningPolicy implements AddressDefiningPolicy
{
    public function isAddressDefinitionAllowedFor(array $addresses, Address $address): bool
    {
        return true;
    }
}
