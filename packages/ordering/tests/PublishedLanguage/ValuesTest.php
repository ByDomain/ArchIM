<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage;

use ArchIM\Ordering\Fixture\Orders;
use ArchIM\Ordering\PublishedLanguage\Address\AddressFactory;
use ArchIM\Ordering\PublishedLanguage\Address\EmailAddress;
use ArchIM\Ordering\PublishedLanguage\Address\GeoAddress;
use ArchIM\Ordering\PublishedLanguage\Pricing\CalculatedPricing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The values of Ordering's published language: what each refuses, and why. */
final class ValuesTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function malformed_value_provider(): iterable
    {
        yield 'blank process id' => [static fn() => new CreateOrder(OrderId::random(), [], [], ' '), 'Process id must not be empty'];
        yield 'blank issue code' => [static fn() => Issue::error(' ', new \DateTimeImmutable('2026-11-24T10:00:00+00:00')), 'Issue code must not be empty'];
        yield 'blank product id of a line' => [static fn() => self::lineOf(' '), 'Product id of an order line must not be empty'];
        yield 'blank party id' => [static fn() => PartySnapshot::of(' ', 'Acme'), 'Party id cannot be empty'];
        yield 'empty party name' => [static fn() => PartySnapshot::of(Orders::ORDERER_PARTY, ''), 'Party name cannot be empty'];
        yield 'party without a role' => [static fn() => PartyInOrder::of(PartySnapshot::of(Orders::ORDERER_PARTY, 'Acme')), 'At least one role must be specified'];
        yield 'role not in upper case' => [static fn() => RoleInOrder::of('orderer'), 'Role in order must be an upper-case name such as ORDERER or RECEIVER_TO, got "orderer"'];
        yield 'email address without a domain' => [static fn() => EmailAddress::of('orders'), 'Invalid email address format: orders'];
        yield 'country code of three letters' => [static fn() => GeoAddress::of('Acme', null, 'Main Street 1', 'Berlin', '10117', 'DEU'), 'Geo address country code must be 2 characters: DEU'];
        yield 'issues keyed by name' => [static fn() => new OrderState(OrderStatus::CANCELLED, ['partner' => Issue::error('PARTNER_UNAVAILABLE', new \DateTimeImmutable('2026-11-24T10:00:00+00:00'))]), 'Order issues must be a list'];
    }

    /** @param \Closure(): mixed $make */
    #[Test]
    #[DataProvider('malformed_value_provider')]
    public function a_value_with_an_empty_or_malformed_part_is_refused(\Closure $make, string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        $make();
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function incomplete_address_provider(): iterable
    {
        yield 'without a type' => [['address' => ['email' => 'orders@acme.example']], 'key "type"'];
        yield 'without the address' => [['type' => EmailAddress::TYPE], 'key "address"'];
    }

    /** @param array<string, mixed> $address */
    #[Test]
    #[DataProvider('incomplete_address_provider')]
    public function an_address_names_its_type_and_holds_the_address(array $address, string $missing): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($missing);

        AddressFactory::create($address);
    }

    #[Test]
    public function a_line_keeps_its_price_and_is_not_priced_without_one(): void
    {
        $line = Orders::line();

        self::assertInstanceOf(CalculatedPricing::class, $line->pricing);
        self::assertInstanceOf(Pricing\NotPricedYet::class, new OrderLine($line->id, $line->productId, $line->quantity, $line->specification, [])->pricing);
    }

    private static function lineOf(string $productId): OrderLine
    {
        $line = Orders::line();

        return new OrderLine($line->id, $productId, $line->quantity, $line->specification, []);
    }
}
