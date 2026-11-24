<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address;

use ByDomain\ArchIM\GlobalLocationNumber;
use ByDomain\ArchIM\ZipCode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class GeoAddressDetailsTest extends TestCase
{
    #[Test]
    public function should_create_geo_address_details_via_constructor(): void
    {
        // given
        $zip = ZipCode::of('12-345');

        // when
        $details = new GeoAddressDetails('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', $zip, 'pl');

        // then
        $this->assertSame('Acme Ltd', $details->name);
        $this->assertSame('Main St', $details->street);
        $this->assertSame('10', $details->building);
        $this->assertSame('2A', $details->flat);
        $this->assertSame('Warsaw', $details->city);
        $this->assertSame($zip, $details->zip);
        $this->assertSame('pl', $details->country);
    }

    #[Test]
    public function should_create_geo_address_details_via_factory_method(): void
    {
        // given
        $zip = ZipCode::of('12-345');

        // when
        $details = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', $zip, 'pl');

        // then
        $this->assertSame('Acme Ltd', $details->name);
        $this->assertSame('Main St', $details->street);
        $this->assertSame('10', $details->building);
        $this->assertSame('2A', $details->flat);
        $this->assertSame('Warsaw', $details->city);
        $this->assertTrue($details->zip->equals($zip));
        $this->assertSame('pl', $details->country);
    }

    #[Test]
    public function should_be_equal_when_all_fields_match(): void
    {
        // given
        $zip = ZipCode::of('12-345');
        $a = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', $zip, 'pl');
        $b = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', $zip, 'pl');

        // expect
        $this->assertTrue($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_name_differs(): void
    {
        $zip = ZipCode::of('12-345');
        $a = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', $zip, 'pl');
        $b = GeoAddressDetails::from('Other Ltd', 'Main St', '10', '2A', 'Warsaw', $zip, 'pl');

        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_street_differs(): void
    {
        $zip = ZipCode::of('12-345');
        $a = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', $zip, 'pl');
        $b = GeoAddressDetails::from('Acme Ltd', 'Second St', '10', '2A', 'Warsaw', $zip, 'pl');

        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_building_differs(): void
    {
        $zip = ZipCode::of('12-345');
        $a = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', $zip, 'pl');
        $b = GeoAddressDetails::from('Acme Ltd', 'Main St', '99', '2A', 'Warsaw', $zip, 'pl');

        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_flat_differs(): void
    {
        $zip = ZipCode::of('12-345');
        $a = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', $zip, 'pl');
        $b = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '3B', 'Warsaw', $zip, 'pl');

        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_city_differs(): void
    {
        $zip = ZipCode::of('12-345');
        $a = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', $zip, 'pl');
        $b = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Krakow', $zip, 'pl');

        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_zip_differs(): void
    {
        $a = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', ZipCode::of('12-345'), 'pl');
        $b = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', ZipCode::of('99-999'), 'pl');

        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_country_differs(): void
    {
        $zip = ZipCode::of('12-345');
        $a = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', $zip, 'pl');
        $b = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', $zip, 'en');

        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_to_different_address_details_type(): void
    {
        $details = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', ZipCode::of('12-345'), 'pl');
        $otherType = GLNAddressDetails::of(new GlobalLocationNumber('1234567890123'));

        $this->assertFalse($details->equals($otherType));
    }
}
