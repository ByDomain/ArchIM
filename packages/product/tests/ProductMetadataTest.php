<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Quantity\Unit;
use PHPUnit\Framework\TestCase;

class ProductMetadataTest extends TestCase
{
    public function test_should_create_empty_metadata(): void
    {
        $metadata = ProductMetadata::empty();

        $this->assertEmpty($metadata->toArray());
        $this->assertFalse($metadata->has('category'));
    }

    public function test_should_create_metadata_from_map(): void
    {
        $metadata = ProductMetadata::of([
            'category' => 'coffee',
            'seasonal' => 'false',
            'brand' => 'Starbucks',
        ]);

        $this->assertTrue($metadata->has('category'));
        $this->assertEquals('coffee', $metadata->get('category'));
        $this->assertEquals('false', $metadata->get('seasonal'));
        $this->assertEquals('Starbucks', $metadata->get('brand'));
    }

    public function test_should_add_metadata_immutably(): void
    {
        $metadata1 = ProductMetadata::empty();
        $metadata2 = $metadata1->with('category', 'coffee');
        $metadata3 = $metadata2->with('seasonal', 'true');

        // Original unchanged
        $this->assertFalse($metadata1->has('category'));

        // Second has category
        $this->assertTrue($metadata2->has('category'));
        $this->assertFalse($metadata2->has('seasonal'));

        // Third has both
        $this->assertTrue($metadata3->has('category'));
        $this->assertTrue($metadata3->has('seasonal'));
    }

    public function test_should_get_with_default(): void
    {
        $metadata = ProductMetadata::of(['category' => 'coffee']);

        $this->assertEquals('coffee', $metadata->getOrDefault('category', 'unknown'));
        $this->assertEquals('unknown', $metadata->getOrDefault('brand', 'unknown'));
    }

    public function test_should_use_metadata_in_product_type(): void
    {
        $productType = new ProductBuilder(
            UuidProductIdentifier::random(),
            ProductName::of('Pumpkin Spice Latte'),
            ProductDescription::of('Seasonal coffee'),
        )
            ->asProductType(Unit::pieces(), ProductTrackingStrategy::IDENTICAL)
            ->withMetadata('category', 'coffee')
            ->withMetadata('seasonal', 'true')
            ->withMetadata('season', 'autumn')
            ->build()
        ;

        $this->assertEquals('coffee', $productType->metadata()->get('category'));
        $this->assertEquals('true', $productType->metadata()->get('seasonal'));
        $this->assertEquals('autumn', $productType->metadata()->get('season'));
    }
}
