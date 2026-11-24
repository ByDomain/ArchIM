<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address\AddressDefiningPolicy;

use ByDomain\ArchIM\Party\Address\Address;

final class NoDuplicateAddressesPolicy implements AddressDefiningPolicy
{
    public function isAddressDefinitionAllowedFor(array $addresses, Address $address): bool
    {
        return !array_any(
            $addresses,
            static fn(Address $existing): bool => $existing::class === $address::class
                && $existing->addressDetails()->equals($address->addressDetails()),
        );
    }
}
