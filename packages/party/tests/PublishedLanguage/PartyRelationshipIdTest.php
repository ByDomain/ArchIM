<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

class PartyRelationshipIdTest extends TestCase
{
    #[Test]
    public function should_be_convertible_to_string_representation_of_its_uuid(): void
    {
        $uuid = Uuid::uuid4();
        $id = PartyRelationshipId::of($uuid);

        $this->assertSame($uuid->toString(), (string) $id);
    }

    #[Test]
    public function should_create_from_string_uuid(): void
    {
        $uuid = Uuid::uuid4();
        $id = PartyRelationshipId::ofString($uuid->toString());

        $this->assertSame($uuid->toString(), (string) $id);
    }

    #[Test]
    public function two_ids_with_same_uuid_should_be_equal(): void
    {
        $uuid = Uuid::uuid4();

        $this->assertTrue(PartyRelationshipId::of($uuid)->equals(PartyRelationshipId::of($uuid)));
    }

    #[Test]
    public function two_ids_with_different_uuids_should_not_be_equal(): void
    {
        $this->assertFalse(PartyRelationshipId::random()->equals(PartyRelationshipId::random()));
    }

    #[Test]
    public function implements_stringable(): void
    {
        $this->assertInstanceOf(\Stringable::class, PartyRelationshipId::random());
    }
}
