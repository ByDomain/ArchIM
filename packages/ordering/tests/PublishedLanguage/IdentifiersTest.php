<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class IdentifiersTest extends TestCase
{
    #[Test]
    public function empty_collection_holds_nothing(): void
    {
        $identifiers = Identifiers::empty();

        self::assertTrue($identifiers->isEmpty());
        self::assertSame([], $identifiers->all());
        self::assertSame([], $identifiers->toArray());
        self::assertNull($identifiers->firstOfType(Identifier::VAT));
    }

    #[Test]
    public function identifiers_are_looked_up_by_type(): void
    {
        $vat = Identifier::of(Identifier::VAT, '351234567890');
        $creditor = Identifier::of('creditor', '709876543210');

        $identifiers = Identifiers::of($vat, $creditor);

        self::assertFalse($identifiers->isEmpty());
        self::assertSame([$vat, $creditor], $identifiers->all());
        self::assertSame([$vat], $identifiers->ofType(Identifier::VAT));
        self::assertSame($creditor, $identifiers->firstOfType('creditor'));
        self::assertNull($identifiers->firstOfType('telepathy'));
    }

    #[Test]
    public function each_identifier_renders_itself_as_its_value(): void
    {
        self::assertSame('351234567890', (string) Identifier::of(Identifier::VAT, '351234567890'));
    }

    #[Test]
    public function collection_survives_a_round_trip_through_its_array_shape(): void
    {
        $identifiers = Identifiers::of(
            Identifier::of(Identifier::VAT, '351234567890'),
            Identifier::of('creditor', '709876543210'),
        );

        self::assertEquals($identifiers, Identifiers::fromArray($identifiers->toArray()));
    }

    #[Test]
    public function identifier_without_a_value_cannot_be_created(): void
    {
        $this->expectExceptionMessage('Identifier value cannot be empty');

        Identifier::of(Identifier::VAT, '');
    }

    #[Test]
    public function identifier_without_a_type_cannot_be_created(): void
    {
        $this->expectExceptionMessage('Identifier type cannot be empty');

        Identifier::of('', '351234567890');
    }
}
