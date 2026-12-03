<?php

declare(strict_types=1);

namespace ArchIM\Party\Address\AddressDefiningPolicy;

use ArchIM\Party\Address\Address;

final class AlwaysAllowAddressDefiningPolicy implements AddressDefiningPolicy
{
    public function isAddressDefinitionAllowedFor(array $addresses, Address $address): bool
    {
        return true;
    }
}
