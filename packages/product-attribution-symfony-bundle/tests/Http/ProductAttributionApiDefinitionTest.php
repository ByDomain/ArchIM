<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle\Http;

use ArchIM\Contract\ProductAttribution\ProductAttributionContract;
use cebe\openapi\Reader;
use cebe\openapi\spec\Schema;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The OpenAPI definition speaks of products and roles as Product attribution's public events do
 * (`product_attribution.definitions.json`), so that the two never tell a client different things.
 */
final class ProductAttributionApiDefinitionTest extends TestCase
{
    #[Test]
    public function a_role_is_read_as_the_public_events_carry_it(): void
    {
        $role = self::schema('Role');
        $definition = self::definitions()['partyRole'];

        self::assertSame($definition['pattern'], $role->pattern);
        self::assertSame($definition['maxLength'], $role->maxLength);
    }

    #[Test]
    public function the_types_of_product_identifier_are_those_of_the_public_events(): void
    {
        $type = self::schema('ProductIdentifier')->properties['type'] ?? null;
        self::assertInstanceOf(Schema::class, $type);

        self::assertSame(self::definitions()['productIdentifier']['properties']['type']['enum'], $type->enum);
    }

    private static function schema(string $name): Schema
    {
        $schema = Reader::readFromYamlFile(ProductAttributionContract::OPENAPI)->components?->schemas[$name] ?? null;
        self::assertInstanceOf(Schema::class, $schema);

        return $schema;
    }

    /** @return array<string, array<string, mixed>> */
    private static function definitions(): array
    {
        return json_decode((string) file_get_contents(ProductAttributionContract::PUBLIC_EVENTS . 'product_attribution.definitions.json'), true, flags: \JSON_THROW_ON_ERROR)['$defs'];
    }
}
