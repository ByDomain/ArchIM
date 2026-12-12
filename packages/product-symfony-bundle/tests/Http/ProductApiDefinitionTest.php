<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Http;

use ArchIM\Contract\Product\ProductContract;
use ArchIM\Product\Relationship\ProductRelationshipType;
use cebe\openapi\Reader;
use cebe\openapi\spec\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The OpenAPI definition summarises a definition, which `product.definitions.json` gives precisely: every closed list
 * of the summary is the schema's, so that the two never tell a client different things.
 */
final class ProductApiDefinitionTest extends TestCase
{
    /** @return iterable<string, array{string, ?string, string, ?string}> OpenAPI schema and property, JSON Schema definition and property */
    public static function closedLists(): iterable
    {
        yield 'the kinds' => ['Kind', null, 'definition', 'kind'];
        yield 'the tracking strategies' => ['TrackingStrategy', null, 'definition', 'trackingStrategy'];
        yield 'the types of product identifier' => ['ProductIdentifier', 'type', 'productIdentifier', 'type'];
        yield 'the types of feature constraint' => ['FeatureConstraint', 'type', 'featureConstraint', 'type'];
        yield 'the types of applicability' => ['Applicability', 'type', 'applicability', 'type'];
        yield 'the types of selection rule' => ['SelectionRule', 'type', 'selectionRule', 'type'];
        yield 'the types of relationship' => ['RelationshipType', null, 'relationshipType', null];
    }

    #[Test]
    #[DataProvider('closedLists')]
    public function a_closed_list_of_the_api_is_that_of_product_s_schema(string $schema, ?string $property, string $definition, ?string $schemaProperty): void
    {
        $openApi = Reader::readFromYamlFile(ProductContract::OPENAPI)->components?->schemas[$schema] ?? null;
        self::assertInstanceOf(Schema::class, $openApi);
        $list = $property === null ? $openApi : $openApi->properties[$property] ?? null;
        self::assertInstanceOf(Schema::class, $list);
        $definitions = json_decode((string) file_get_contents(ProductContract::PUBLIC_EVENTS . 'product.definitions.json'), true, flags: \JSON_THROW_ON_ERROR)['$defs'];

        self::assertSame(($schemaProperty === null ? $definitions[$definition] : $definitions[$definition]['properties'][$schemaProperty])['enum'], $list->enum);
    }

    #[Test]
    public function the_types_of_relationship_are_product_s_vocabulary(): void
    {
        $openApi = Reader::readFromYamlFile(ProductContract::OPENAPI)->components?->schemas['RelationshipType'] ?? null;
        self::assertInstanceOf(Schema::class, $openApi);

        self::assertSame(array_column(ProductRelationshipType::cases(), 'value'), $openApi->enum);
    }

    #[Test]
    public function the_fields_a_definition_requires_are_those_of_product_s_schema(): void
    {
        $openApi = Reader::readFromYamlFile(ProductContract::OPENAPI)->components?->schemas['Definition'] ?? null;
        self::assertInstanceOf(Schema::class, $openApi);
        $definitions = json_decode((string) file_get_contents(ProductContract::PUBLIC_EVENTS . 'product.definitions.json'), true, flags: \JSON_THROW_ON_ERROR)['$defs'];

        self::assertSame($definitions['definition']['required'], $openApi->required);
        self::assertSame(array_keys($definitions['definition']['properties']), array_keys($openApi->properties));
    }
}
