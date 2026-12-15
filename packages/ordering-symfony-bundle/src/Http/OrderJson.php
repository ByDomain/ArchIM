<?php

declare(strict_types=1);

namespace ArchIM\OrderingSymfonyBundle\Http;

use ArchIM\Ordering\PublishedLanguage\Address\EmailAddress;
use ArchIM\Ordering\PublishedLanguage\Address\GeoAddress;
use ArchIM\Ordering\PublishedLanguage\Issue;
use ArchIM\Ordering\PublishedLanguage\OrderLine;
use ArchIM\Ordering\PublishedLanguage\OrderLineId;
use ArchIM\Ordering\PublishedLanguage\OrderSummary;
use ArchIM\Ordering\PublishedLanguage\PartyInOrder;
use ArchIM\Ordering\PublishedLanguage\Pricing\ArbitraryPricing;
use ArchIM\Ordering\PublishedLanguage\Pricing\CalculatedPricing;
use ArchIM\Ordering\PublishedLanguage\Pricing\EstimatedPricing;
use ArchIM\Ordering\PublishedLanguage\Pricing\NotPricedYet;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Ramsey\Uuid\Uuid;

/**
 * Orders as Ordering's HTTP API reads and answers them: parties and lines in the shapes Ordering publishes them in
 * (`public.ordering.order_confirmed`), so that an order is sent as the document its confirmation carries. Every field
 * is read before the model sees it: a missing field, one of the wrong type, a value outside a closed list or an amount
 * of money that is no decimal number is a malformed request (`400`); a value the model does not accept (a role that is
 * no upper-case name, a negative quantity, roles a process's policy refuses) is answered as invalid by it (`422`).
 */
final class OrderJson
{
    private const string AMOUNT = '/^-?[0-9]+(\.[0-9]+)?$/';

    private const string CURRENCY = '/^[A-Z]{3}$/';

    /** @return array<string, mixed> */
    public static function order(OrderSummary $order): array
    {
        return [
            'orderId' => (string) $order->orderId,
            'processId' => $order->processId,
            'status' => $order->status->value,
            'issues' => array_map(static fn(Issue $issue): array => $issue->toArray(), $order->issues),
            'parties' => array_map(static fn(PartyInOrder $party): array => $party->toArray(), $order->parties),
            'lines' => array_map(static fn(OrderLine $line): array => $line->toArray(), $order->lines),
        ];
    }

    /**
     * @param list<OrderSummary> $orders
     *
     * @return array{orders: list<array<string, mixed>>}
     */
    public static function orders(array $orders): array
    {
        return ['orders' => array_map(self::order(...), $orders)];
    }

    /** @return list<PartyInOrder> the order-level parties the body carries in `parties` */
    public static function parties(JsonBody $body): array
    {
        return array_map(self::party(...), $body->requiredObjects('parties'));
    }

    /**
     * The lines the body of an order carries in `lines`, each under the id it gives it; none when there are none.
     *
     * @return list<OrderLine>
     */
    public static function lines(JsonBody $body): array
    {
        return array_map(static function (JsonBody $line): OrderLine {
            $id = $line->string('id');
            if (!Uuid::isValid($id)) {
                throw new MalformedRequest(\sprintf('The id of a line is a UUID, not %s', $id));
            }

            return self::line(OrderLineId::ofString($id), $line);
        }, $body->objects('lines'));
    }

    /** A line under the id its path gives it, as the body carries it. */
    public static function line(OrderLineId $id, JsonBody $line): OrderLine
    {
        $quantity = $line->object('quantity');
        $unit = $quantity->object('unit');

        return OrderLine::fromArray([
            'id' => (string) $id,
            'productId' => $line->string('productId'),
            'quantity' => ['amount' => $quantity->string('amount'), 'unit' => ['symbol' => $unit->string('symbol'), 'name' => $unit->string('name')]],
            'specification' => $line->object('specification')->entries(),
            'parties' => array_map(static fn(JsonBody $party): array => self::party($party)->toArray(), $line->objects('parties')),
            'pricing' => self::pricing($line->object('pricing')),
        ]);
    }

    /** Whether the parties sent are the order's: the same parties in the same roles, whatever their order. */
    public static function sameParties(array $sent, array $ordered): bool
    {
        $canonical = static function (array $parties): array {
            $parties = array_map(static fn(PartyInOrder $party): string => self::canonical($party->toArray()), $parties);
            sort($parties);

            return $parties;
        };

        return $canonical($sent) === $canonical($ordered);
    }

    /** Whether the line sent is the line as the order holds it. */
    public static function sameLine(OrderLine $sent, OrderLine $ordered): bool
    {
        return self::canonical($sent->toArray()) === self::canonical($ordered->toArray());
    }

    private static function party(JsonBody $party): PartyInOrder
    {
        $snapshot = $party->object('partySnapshot');

        return PartyInOrder::fromArray([
            'partySnapshot' => [
                'partyId' => $snapshot->string('partyId'),
                'name' => $snapshot->string('name'),
                'addresses' => array_map(self::address(...), $snapshot->objects('addresses')),
                'identifiers' => array_map(static fn(JsonBody $identifier): array => ['type' => $identifier->string('type'), 'value' => $identifier->string('value')], $snapshot->objects('identifiers')),
            ],
            'roles' => $party->requiredStrings('roles'),
        ]);
    }

    /** @return array{type: string, address: array<string, ?string>} */
    private static function address(JsonBody $address): array
    {
        $type = self::oneOf($address->string('type'), 'the type of an address', [EmailAddress::TYPE, GeoAddress::TYPE]);
        $fields = $address->object('address');

        return ['type' => $type, 'address' => match ($type) {
            EmailAddress::TYPE => ['email' => $fields->string('email')],
            default => [
                'name' => $fields->string('name'),
                'supplement' => $fields->optionalString('supplement'),
                'street' => $fields->string('street'),
                'city' => $fields->string('city'),
                'zipCode' => $fields->string('zipCode'),
                'countryCode' => $fields->string('countryCode'),
            ],
        }];
    }

    /** @return array<string, mixed> */
    private static function pricing(JsonBody $pricing): array
    {
        $type = self::oneOf($pricing->string('type'), 'the type of a pricing', [NotPricedYet::TYPE, CalculatedPricing::TYPE, EstimatedPricing::TYPE, ArbitraryPricing::TYPE]);
        if ($type === NotPricedYet::TYPE) {
            return ['type' => $type];
        }
        $priced = [
            'type' => $type,
            'unitPrice' => self::money($pricing->object('unitPrice')),
            'totalPrice' => self::money($pricing->object('totalPrice')),
            'pricedAt' => $pricing->moment('pricedAt')->format(\DATE_ATOM),
        ];

        return $type === ArbitraryPricing::TYPE
            ? $priced + ['reason' => $pricing->string('reason')]
            : $priced + ['breakdownItems' => array_map(self::breakdown(...), $pricing->objects('breakdownItems'))];
    }

    /** @return array<string, mixed> */
    private static function breakdown(JsonBody $item): array
    {
        return [
            'componentName' => $item->string('componentName'),
            'role' => $item->optionalString('role'),
            'attributes' => $item->object('attributes')->entries(),
            'unitPrice' => self::money($item->object('unitPrice')),
            'totalPrice' => self::money($item->object('totalPrice')),
            'children' => array_map(self::breakdown(...), $item->objects('children')),
        ];
    }

    /** @return array{amount: string, currencyCode: string} */
    private static function money(JsonBody $money): array
    {
        $amount = $money->string('amount');
        $currency = $money->string('currencyCode');
        if (preg_match(self::AMOUNT, $amount) !== 1) {
            throw new MalformedRequest(\sprintf('An amount of money is a decimal number such as 1250.50, not "%s"', $amount));
        }
        if (preg_match(self::CURRENCY, $currency) !== 1) {
            throw new MalformedRequest(\sprintf('A currency is its ISO 4217 code such as PLN, not "%s"', $currency));
        }

        return ['amount' => $amount, 'currencyCode' => $currency];
    }

    /** @param list<string> $values */
    private static function oneOf(string $value, string $what, array $values): string
    {
        if (!\in_array($value, $values, true)) {
            throw new MalformedRequest(\sprintf('"%s" is not %s: %s', $value, $what, implode(', ', $values)));
        }

        return $value;
    }

    /** JSON of a value whose objects have their members sorted, so that two values compare whatever their order. */
    private static function canonical(mixed $value): string
    {
        $sorted = static function (mixed $value) use (&$sorted): mixed {
            if (!\is_array($value)) {
                return $value;
            }
            $value = array_map($sorted, $value);
            if (!array_is_list($value)) {
                ksort($value);
            }

            return $value;
        };

        return json_encode($sorted($value), \JSON_THROW_ON_ERROR);
    }
}
