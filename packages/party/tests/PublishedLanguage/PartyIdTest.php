<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

class PartyIdTest extends TestCase
{
    #[Test]
    public function two_party_ids_should_not_be_equal_when_created_for_different_values(): void
    {
        // given
        $firstPartyId = new PartyId(Uuid::uuid4());
        $secondPartyId = PartyId::random();

        // expect
        $this->assertFalse($firstPartyId->equals($secondPartyId));
    }

    #[Test]
    public function two_party_ids_should_be_equal_when_created_for_the_same_value(): void
    {
        // given
        $value = Uuid::uuid4();

        // expect
        $this->assertTrue(PartyId::of($value)->equals(PartyId::of($value)));
    }

    #[Test]
    public function party_id_is_convertible_to_the_value_it_was_created_from(): void
    {
        // given
        $value = Uuid::uuid4();
        $partyId = PartyId::ofString((string) $value);

        // expect
        $this->assertEquals($value->toString(), (string) $partyId);
    }
}
