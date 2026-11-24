<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Fixture;

use ByDomain\ArchIM\Messaging\Reply\ReplyTo;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Address\EmailAddress;
use ByDomain\ArchIM\Ordering\PublishedLanguage\CreateOrder;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLine;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLineId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLineSpecification;
use ByDomain\ArchIM\Ordering\PublishedLanguage\PartyInOrder;
use ByDomain\ArchIM\Ordering\PublishedLanguage\PartySnapshot;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Pricing\CalculatedPricing;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Pricing\PriceBreakdown;
use ByDomain\ArchIM\Ordering\PublishedLanguage\RoleInOrder;
use ByDomain\ArchIM\Quantity\Money\Money;
use ByDomain\ArchIM\Quantity\Quantity;
use ByDomain\ArchIM\Quantity\Unit;

final class Orders
{
    public const string PROCESS = 'service-visit';
    public const string ORDERER_PARTY = '52409130-f7d0-4a67-8aa0-04b615fff7d7';
    public const string EXECUTOR_PARTY = '8d7e57ae-18dd-4799-89d3-13176aea6e0e';
    public const string CONTACT_PARTY = 'a5f4c722-9b59-446b-892c-4086793be1fe';

    /** @param list<OrderLine> $lines */
    public static function create(OrderId $orderId, ?ReplyTo $replyTo = null, string $processId = self::PROCESS, array $lines = []): CreateOrder
    {
        return new CreateOrder(
            $orderId,
            $lines === [] ? [self::line()] : $lines,
            [
                PartyInOrder::of(PartySnapshot::of(self::ORDERER_PARTY, 'Acme', EmailAddress::of('orders@acme.example')), RoleInOrder::of(RoleInOrder::ORDERER), RoleInOrder::of(RoleInOrder::PAYER)),
                PartyInOrder::of(PartySnapshot::of(self::EXECUTOR_PARTY, 'Service Partner'), RoleInOrder::of(RoleInOrder::EXECUTOR)),
            ],
            $processId,
            $replyTo,
        );
    }

    /** @param list<PartyInOrder> $parties */
    public static function line(?OrderLineId $id = null, array $parties = []): OrderLine
    {
        return new OrderLine(
            $id ?? OrderLineId::random(),
            'coffee-machine-service',
            Quantity::of(2, Unit::hours()),
            OrderLineSpecification::of(['model' => 'X1', 'component.grinder' => 'G2']),
            $parties,
            new CalculatedPricing(
                Money::of('120', 'PLN'),
                Money::of('240', 'PLN'),
                new \DateTimeImmutable('2026-11-24 09:00:00'),
                [new PriceBreakdown('labour', Money::of('100', 'PLN'), Money::of('200', 'PLN'), role: 'base', attributes: ['rate' => 'standard']),
                    new PriceBreakdown('vat', Money::of('20', 'PLN'), Money::of('40', 'PLN'), role: 'tax', attributes: ['rate' => '23'])],
            ),
        );
    }

    public static function contactOnLine(): PartyInOrder
    {
        return PartyInOrder::of(PartySnapshot::of(self::CONTACT_PARTY, 'Site manager'), RoleInOrder::of(RoleInOrder::DELIVERY_CONTACT));
    }

    public static function partyOnLine(string $role, string $name = 'Someone'): PartyInOrder
    {
        return PartyInOrder::of(PartySnapshot::of(self::CONTACT_PARTY, $name), RoleInOrder::of($role));
    }
}
