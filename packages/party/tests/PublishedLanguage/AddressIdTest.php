<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

class AddressIdTest extends TestCase
{
    #[Test]
    public function two_address_ids_should_not_be_equal_when_created_for_different_values(): void
    {
        // given
        $firstAddressId = new AddressId(Uuid::uuid4());
        $secondAddressId = AddressId::of(Uuid::uuid4());

        // expect
        $this->assertFalse($firstAddressId->equals($secondAddressId));
    }

    #[Test]
    public function two_address_ids_should_be_equal_when_created_for_the_same_value(): void
    {
        // given
        $value = AddressId::random();

        // expect
        $this->assertTrue($value->equals($value));
    }

    #[Test]
    public function address_id_is_convertible_to_the_value_it_was_created_from(): void
    {
        // given
        $value = Uuid::uuid4();
        $addressId = AddressId::ofString((string) $value);

        // expect
        $this->assertEquals($value->toString(), (string) $addressId);
    }
}
