<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address\AddressDefiningPolicy;

use ByDomain\ArchIM\Party\Address\Address;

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
