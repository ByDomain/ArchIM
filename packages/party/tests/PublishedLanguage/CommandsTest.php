<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage;

use ArchIM\GlobalLocationNumber;
use ArchIM\Party\Address\GLNAddress;
use ArchIM\Party\Address\GLNAddressDetails;
use ArchIM\Party\Capability\Capability;
use ArchIM\Party\Capability\OperatingScope\LocationScope;
use ArchIM\Party\Capability\OperatingScope\ProductScope;
use ArchIM\Party\PublishedLanguage\Command\AddCapability;
use ArchIM\Party\PublishedLanguage\Command\DefineAddress;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CommandsTest extends TestCase
{
    #[Test]
    public function an_address_is_defined_for_the_party_it_belongs_to(): void
    {
        $address = new GLNAddress(AddressId::random(), PartyId::random(), GLNAddressDetails::of(new GlobalLocationNumber('1111111111111')), []);

        $this->expectExceptionMessage('DefineAddress.partyId must match address.partyId()');
        new DefineAddress(PartyId::random(), $address, new \DateTimeImmutable('2026-04-18T10:00:00+00:00'));
    }

    #[Test]
    public function a_capability_is_added_to_the_party_it_belongs_to(): void
    {
        $capability = Capability::forParty(PartyId::random())->type('service.coffee-machines')->withScope(ProductScope::of('grinder'))->build();

        $this->expectExceptionMessage('AddCapability.partyId must match capability.partyId');
        new AddCapability(PartyId::random(), $capability, new \DateTimeImmutable('2026-04-18T10:00:00+00:00'));
    }

    #[Test]
    public function a_capability_with_more_scopes_is_not_the_same_content(): void
    {
        $party = PartyId::random();
        $narrow = Capability::forParty($party)->type('service.coffee-machines')->withScope(ProductScope::of('grinder'))->build();
        $wide = Capability::forParty($party)->type('service.coffee-machines')->withScope(ProductScope::of('grinder'))->withScope(LocationScope::of('Warsaw'))->build();

        self::assertFalse($narrow->hasSameContentAs($wide));
        self::assertFalse($wide->hasSameContentAs($narrow));
    }
}
