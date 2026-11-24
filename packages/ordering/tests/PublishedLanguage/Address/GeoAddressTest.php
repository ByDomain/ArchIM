<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Address;

use Assert\AssertionFailedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GeoAddressTest extends TestCase
{
    #[Test]
    public function is_identified_as_a_geo_address(): void
    {
        self::assertSame('geo', GeoAddress::TYPE);
        self::assertSame(GeoAddress::TYPE, new GeoAddress('a debtor', null, 'Main Street 1', 'Berlin', '10117', 'DE')->type());
    }

    #[Test]
    public function renders_every_locational_part_as_a_single_line(): void
    {
        $address = new GeoAddress('a debtor', 'Building 1', 'Main Street 1', 'Berlin', '10117', 'DE');

        self::assertSame('Building 1, Main Street 1, 10117 Berlin, DE', (string) $address);
    }

    #[Test]
    public function renders_without_a_supplement_when_there_is_none(): void
    {
        $address = new GeoAddress('a debtor', null, 'Main Street 1', 'Berlin', '10117', 'DE');

        self::assertSame('Main Street 1, 10117 Berlin, DE', (string) $address);
    }

    #[Test]
    public function does_not_render_the_name_because_it_names_the_party_not_the_place(): void
    {
        $nameOnly = new GeoAddress('a debtor', null, '', '', '', '');

        self::assertSame('', (string) $nameOnly);
        self::assertTrue($nameOnly->isEmpty());
    }

    #[Test]
    public function treats_blank_parts_as_absent(): void
    {
        $blank = new GeoAddress('', '   ', '  ', '', '', '');

        self::assertSame('', (string) $blank);
        self::assertTrue($blank->isEmpty());
    }

    #[Test]
    #[DataProvider('partiallyLocatedAddresses')]
    public function is_not_empty_once_any_locational_part_is_known(GeoAddress $address, string $expectedRendering): void
    {
        self::assertFalse($address->isEmpty());
        self::assertSame($expectedRendering, (string) $address);
    }

    /**
     * @return \Generator<string, array{GeoAddress, string}>
     */
    public static function partiallyLocatedAddresses(): \Generator
    {
        yield 'street only' => [new GeoAddress('', null, 'Main Street 1', '', '', ''), 'Main Street 1'];

        yield 'city without a zip code' => [new GeoAddress('', null, '', 'Berlin', '', ''), 'Berlin'];

        yield 'zip code without a city' => [new GeoAddress('', null, '', '', '10117', ''), '10117'];

        yield 'country code only' => [new GeoAddress('', null, '', '', '', 'DE'), 'DE'];

        yield 'supplement only' => [new GeoAddress('', 'Building 1', '', '', '', ''), 'Building 1'];
    }

    #[Test]
    public function survives_a_round_trip_through_its_array_shape(): void
    {
        $address = new GeoAddress('a debtor', 'Building 1', 'Main Street 1', 'Berlin', '10117', 'DE');

        self::assertSame([
            'name' => 'a debtor',
            'supplement' => 'Building 1',
            'street' => 'Main Street 1',
            'city' => 'Berlin',
            'zipCode' => '10117',
            'countryCode' => 'DE',
        ], $address->toArray());
        self::assertEquals($address, GeoAddress::fromArray($address->toArray()));
    }

    #[Test]
    public function a_persisted_incomplete_address_still_rehydrates(): void
    {
        $persisted = ['name' => 'a debtor', 'supplement' => null, 'street' => 'Main Street 1', 'city' => '', 'zipCode' => '', 'countryCode' => ''];

        self::assertEquals(new GeoAddress('a debtor', null, 'Main Street 1', '', '', ''), GeoAddress::fromArray($persisted));
    }

    #[Test]
    public function the_write_boundary_accepts_a_complete_address(): void
    {
        self::assertEquals(
            new GeoAddress('a debtor', 'Building 1', 'Main Street 1', 'Berlin', '10117', 'DE'),
            GeoAddress::of('a debtor', 'Building 1', 'Main Street 1', 'Berlin', '10117', 'DE'),
        );
    }

    #[Test]
    public function the_write_boundary_accepts_an_address_nobody_filled_in(): void
    {
        self::assertTrue(GeoAddress::of('', null, '', '', '', '')->isEmpty());
        self::assertTrue(GeoAddress::of('a debtor', null, '', '', '', '')->isEmpty());
    }

    #[Test]
    #[DataProvider('incompleteAddresses')]
    public function the_write_boundary_rejects_a_partially_filled_address(
        string $street,
        string $city,
        string $zipCode,
        string $countryCode,
    ): void {
        $this->expectException(AssertionFailedException::class);

        GeoAddress::of('a debtor', null, $street, $city, $zipCode, $countryCode);
    }

    /**
     * @return \Generator<string, array{string, string, string, string}>
     */
    public static function incompleteAddresses(): \Generator
    {
        yield 'street only' => ['Main Street 1', '', '', ''];

        yield 'country code only' => ['', '', '', 'DE'];

        yield 'no street' => ['', 'Berlin', '10117', 'DE'];

        yield 'no city' => ['Main Street 1', '', '10117', 'DE'];

        yield 'no zip code' => ['Main Street 1', 'Berlin', '', 'DE'];

        yield 'no country code' => ['Main Street 1', 'Berlin', '10117', ''];

        yield 'country name instead of code' => ['Main Street 1', 'Berlin', '10117', 'Germany'];
    }

    #[Test]
    public function the_write_boundary_checks_the_country_code_length_only(): void
    {
        self::assertSame('de', GeoAddress::of('a debtor', null, 'Main Street 1', 'Berlin', '10117', 'de')->countryCode);
        self::assertSame('XX', GeoAddress::of('a debtor', null, 'Main Street 1', 'Berlin', '10117', 'XX')->countryCode);
    }
}
