<?php

declare(strict_types=1);

namespace ArchIM\Party\Address\AddressDefiningPolicy;

use ArchIM\Party\Address\Address;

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
