<?php

declare(strict_types=1);

namespace ArchIM\Party\Address\AddressDefiningPolicy;

use ArchIM\Party\Address\Address;

final class CompositeAddressDefiningPolicy implements AddressDefiningPolicy
{
    /** @var AddressDefiningPolicy[] */
    private array $policies;

    public function __construct(AddressDefiningPolicy ...$policies)
    {
        $this->policies = $policies;
    }

    public function isAddressDefinitionAllowedFor(array $addresses, Address $address): bool
    {
        return array_all(
            $this->policies,
            static fn(AddressDefiningPolicy $policy): bool => $policy->isAddressDefinitionAllowedFor($addresses, $address),
        );
    }
}
