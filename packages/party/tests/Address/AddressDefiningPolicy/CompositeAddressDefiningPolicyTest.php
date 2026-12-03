<?php

declare(strict_types=1);

namespace ArchIM\Party\Address\AddressDefiningPolicy;

use ArchIM\GlobalLocationNumber;
use ArchIM\Party\Address\Address;
use ArchIM\Party\Address\GLNAddress;
use ArchIM\Party\Address\GLNAddressDetails;
use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\PartyId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CompositeAddressDefiningPolicyTest extends TestCase
{
    #[Test]
    public function should_allow_when_no_policies_provided(): void
    {
        $composite = new CompositeAddressDefiningPolicy();

        $this->assertTrue($composite->isAddressDefinitionAllowedFor([], $this->anyAddress()));
    }

    #[Test]
    public function should_allow_when_all_inner_policies_allow(): void
    {
        $composite = new CompositeAddressDefiningPolicy(
            new AlwaysAllowAddressDefiningPolicy(),
            new AlwaysAllowAddressDefiningPolicy(),
        );

        $this->assertTrue($composite->isAddressDefinitionAllowedFor([], $this->anyAddress()));
    }

    #[Test]
    public function should_reject_when_any_inner_policy_rejects(): void
    {
        $rejecting = new class implements AddressDefiningPolicy {
            public function isAddressDefinitionAllowedFor(array $addresses, Address $address): bool
            {
                return false;
            }
        };
        $composite = new CompositeAddressDefiningPolicy(
            new AlwaysAllowAddressDefiningPolicy(),
            $rejecting,
        );

        $this->assertFalse($composite->isAddressDefinitionAllowedFor([], $this->anyAddress()));
    }

    private function anyAddress(): Address
    {
        return new GLNAddress(
            AddressId::random(),
            PartyId::random(),
            GLNAddressDetails::of(new GlobalLocationNumber('1234567890123')),
            [],
        );
    }
}
