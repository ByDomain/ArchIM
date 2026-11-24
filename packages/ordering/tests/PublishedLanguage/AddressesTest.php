<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use ByDomain\ArchIM\Ordering\PublishedLanguage\Address\EmailAddress;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Address\GeoAddress;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AddressesTest extends TestCase
{
    #[Test]
    public function empty_collection_holds_nothing(): void
    {
        $addresses = Addresses::empty();

        self::assertTrue($addresses->isEmpty());
        self::assertSame([], $addresses->all());
        self::assertSame([], $addresses->toArray());
        self::assertNull($addresses->firstOfType(EmailAddress::TYPE));
    }

    #[Test]
    public function addresses_are_looked_up_by_type(): void
    {
        $email = new EmailAddress('debtor@example.com');
        $geo = new GeoAddress('a debtor', 'Building 1', 'Main Street 1', 'Berlin', '10117', 'DE');

        $addresses = Addresses::of($email, $geo);

        self::assertFalse($addresses->isEmpty());
        self::assertSame([$email, $geo], $addresses->all());
        self::assertSame([$geo], $addresses->ofType(GeoAddress::TYPE));
        self::assertSame($email, $addresses->firstOfType(EmailAddress::TYPE));
    }

    #[Test]
    public function each_address_renders_itself_as_a_single_string(): void
    {
        self::assertSame('debtor@example.com', (string) new EmailAddress('debtor@example.com'));
        self::assertSame(
            'Building 1, Main Street 1, 10117 Berlin, DE',
            (string) new GeoAddress('a debtor', 'Building 1', 'Main Street 1', 'Berlin', '10117', 'DE'),
        );
        self::assertSame('Main Street 1, 10117 Berlin, DE', (string) new GeoAddress('a debtor', null, 'Main Street 1', 'Berlin', '10117', 'DE'));
    }

    #[Test]
    public function collection_survives_a_round_trip_through_its_array_shape(): void
    {
        $addresses = Addresses::of(
            new EmailAddress('debtor@example.com'),
            new GeoAddress('a debtor', 'Building 1', 'Main Street 1', 'Berlin', '10117', 'DE'),
        );

        self::assertEquals($addresses, Addresses::fromArray($addresses->toArray()));
    }

    #[Test]
    public function unknown_address_type_cannot_be_restored(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException('Unable to convert address type: telepathy'));

        Addresses::fromArray([['type' => 'telepathy', 'address' => ['value' => 'think louder']]]);
    }
}
