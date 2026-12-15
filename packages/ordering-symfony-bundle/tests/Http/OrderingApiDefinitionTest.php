<?php

declare(strict_types=1);

namespace ArchIM\OrderingSymfonyBundle\Http;

use ArchIM\Contract\Ordering\OrderingContract;
use cebe\openapi\Reader;
use cebe\openapi\spec\Schema;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The OpenAPI definition speaks of parties, lines, prices and money as Ordering's public events do
 * (`public.ordering.order_confirmed`), since the API reads and answers them in those shapes: the two never tell a client
 * different things.
 */
final class OrderingApiDefinitionTest extends TestCase
{
    #[Test]
    public function a_party_is_read_as_the_public_events_carry_it(): void
    {
        $events = self::definitions()['partyInOrder'];
        $api = self::schema('PartyInOrder');
        $snapshot = self::property($api, 'partySnapshot');
        $roles = self::property($api, 'roles');
        $address = self::schema('Address');

        self::assertSame($events['required'], $api->required);
        self::assertSame($events['properties']['partySnapshot']['required'], $snapshot->required);
        self::assertSame([$events['properties']['roles']['minItems'], $events['properties']['roles']['items']['pattern']], [$roles->minItems, self::items($roles)->pattern]);
        self::assertSame($events['properties']['partySnapshot']['properties']['addresses']['items']['properties']['type']['enum'], self::property($address, 'type')->enum);
    }

    #[Test]
    public function a_line_is_read_as_the_public_events_carry_it(): void
    {
        $events = self::event()['properties']['lines']['items'];
        $api = self::schema('LineDefinition');
        $quantity = self::property($api, 'quantity');

        self::assertSame(array_values(array_diff($events['required'], ['id'])), $api->required, 'the id is in the path, or beside the definition in an order');
        self::assertSame($events['properties']['quantity']['properties']['amount']['pattern'], self::property($quantity, 'amount')->pattern);
    }

    #[Test]
    public function a_price_and_money_are_read_as_the_public_events_carry_them(): void
    {
        $money = self::definitions()['money'];
        $api = self::schema('Money');

        self::assertSame(self::definitions()['pricing']['properties']['type']['enum'], self::property(self::schema('Pricing'), 'type')->enum);
        self::assertSame(self::definitions()['breakdown']['required'], self::schema('Breakdown')->required);
        self::assertSame($money['required'], $api->required);
        self::assertSame($money['properties']['currencyCode']['pattern'], self::property($api, 'currencyCode')->pattern);
    }

    private static function schema(string $name): Schema
    {
        $schema = Reader::readFromYamlFile(OrderingContract::OPENAPI)->components?->schemas[$name] ?? null;
        self::assertInstanceOf(Schema::class, $schema);

        return $schema;
    }

    private static function property(Schema $schema, string $name): Schema
    {
        $property = $schema->properties[$name] ?? null;
        self::assertInstanceOf(Schema::class, $property, $name);

        return $property;
    }

    private static function items(Schema $schema): Schema
    {
        self::assertInstanceOf(Schema::class, $schema->items);

        return $schema->items;
    }

    /** @return array<string, mixed> */
    private static function event(): array
    {
        return json_decode((string) file_get_contents(OrderingContract::PUBLIC_EVENTS . 'public.ordering.order_confirmed.json'), true, flags: \JSON_THROW_ON_ERROR);
    }

    /** @return array<string, array<string, mixed>> */
    private static function definitions(): array
    {
        return self::event()['$defs'];
    }
}
