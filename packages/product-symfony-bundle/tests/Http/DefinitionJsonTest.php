<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Http;

use ArchIM\Contract\Product\ProductContract;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\Testing\JsonSchemaContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class DefinitionJsonTest extends TestCase
{
    /** @return iterable<string, array{array<string, mixed>}> the definitions the examples of Product's published versions carry */
    public static function publishedDefinitions(): iterable
    {
        foreach (['public.product.product_type_version_published', 'public.product.package_type_version_published'] as $event) {
            foreach (JsonSchemaContract::examples(ProductContract::PUBLIC_EVENTS . $event . '.json') as $index => $example) {
                yield \sprintf('%s, example %d', $event, $index) => [$example['definition']];
            }
        }
    }

    /**
     * A definition is read as Product publishes it, and answered as it was sent: lossless both ways, so that a client
     * sends back what it read.
     *
     * @param array<string, mixed> $definition
     */
    #[Test]
    #[DataProvider('publishedDefinitions')]
    public function a_definition_is_read_and_answered_in_the_shape_product_publishes_it_in(array $definition): void
    {
        $read = DefinitionJson::definition(JsonBody::of(Request::create('/', 'PUT', content: json_encode($definition, \JSON_THROW_ON_ERROR))));

        self::assertEquals($definition, DefinitionJson::of($read));
        JsonSchemaContract::assertMatches(ProductContract::PUBLIC_EVENTS . 'product.definitions.json', DefinitionJson::of($read), '#/$defs/definition');
    }

    /** The precise shape the scenarios check what the API sends and answers against: a part of the shared schema. */
    #[Test]
    public function the_shape_of_a_definition_refuses_what_is_not_one(): void
    {
        JsonSchemaContract::assertRejects(ProductContract::PUBLIC_EVENTS . 'product.definitions.json', ['kind' => 'SERVICE_TYPE'], '#/$defs/definition');
    }
}
