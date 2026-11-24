<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\Repository;

use ByDomain\ArchIM\Product\Fixtures\Resource;
use ByDomain\ArchIM\Product\ProductTrackingStrategy;
use ByDomain\ArchIM\Product\ProductTypeFactory\ApplicabilityConstraintFactory;
use ByDomain\ArchIM\Product\ProductTypeFactory\ConfigurableProductTypeFactory;
use ByDomain\ArchIM\Product\ProductTypeFactory\FeatureValueConstraintFactory;
use ByDomain\ArchIM\Product\TextualProductIdentifier;
use PHPUnit\Framework\TestCase;

final class JsonFileProductTypeRepositoryTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/json-product-type-repo-' . uniqid(more_entropy: true);
        mkdir($this->tmpDir);
    }

    protected function tearDown(): void
    {
        foreach ((array) glob($this->tmpDir . '/*') as $file) {
            @unlink((string) $file);
        }
        @rmdir($this->tmpDir);
    }

    public function test_loads_all_product_types_from_index(): void
    {
        $this->writeFixture();
        $repo = $this->buildRepository();

        $all = $repo->findAll();

        self::assertCount(1, $all);
        self::assertEquals('example-product-type', $all[0]->id());
    }

    public function test_finds_by_id_value(): void
    {
        $this->writeFixture();
        $repo = $this->buildRepository();

        $productType = $repo->findByIdValue('example-product-type');

        self::assertNotNull($productType);
        self::assertEquals('example-product-type', $productType->id());
    }

    public function test_finds_by_id(): void
    {
        $this->writeFixture();
        $repo = $this->buildRepository();

        $productType = $repo->findById(TextualProductIdentifier::of('example-product-type'));

        self::assertNotNull($productType);
        self::assertEquals('example-product-type', $productType->id());
    }

    public function test_returns_null_for_unknown_id_value(): void
    {
        $this->writeFixture();
        $repo = $this->buildRepository();

        self::assertNull($repo->findByIdValue('nonexistent'));
    }

    public function test_returns_null_for_unknown_id(): void
    {
        $this->writeFixture();
        $repo = $this->buildRepository();

        self::assertNull($repo->findById(TextualProductIdentifier::of('nonexistent')));
    }

    public function test_finds_by_tracking_strategy(): void
    {
        $this->writeFixture();
        $repo = $this->buildRepository();

        $results = $repo->findByTrackingStrategy(ProductTrackingStrategy::INDIVIDUALLY_TRACKED);

        self::assertCount(1, $results);
        self::assertEquals('example-product-type', $results[0]->id());
    }

    public function test_cache_reads_files_only_once(): void
    {
        $this->writeFixture();
        $repo = $this->buildRepository();

        $repo->findAll();

        // Remove files — second call must still succeed via cache
        foreach ((array) glob($this->tmpDir . '/*') as $file) {
            unlink((string) $file);
        }

        $all = $repo->findAll();
        self::assertCount(1, $all);
    }

    public function test_save_throws_logic_exception(): void
    {
        $this->writeFixture();
        $repo = $this->buildRepository();
        $productType = $repo->findAll()[0];

        $this->expectException(\LogicException::class);

        $repo->save($productType);
    }

    public function test_remove_throws_logic_exception(): void
    {
        $this->writeFixture();
        $repo = $this->buildRepository();

        $this->expectException(\LogicException::class);

        $repo->remove(TextualProductIdentifier::of('example-product-type'));
    }

    public function test_throws_when_registry_file_is_missing(): void
    {
        $repo = $this->buildRepository();

        $this->expectException(InvalidProductConfigurationException::class);
        $this->expectExceptionMessage('Product configuration registry not found');

        $repo->findAll();
    }

    public function test_throws_when_referenced_product_file_is_missing(): void
    {
        file_put_contents(
            $this->tmpDir . '/all.json',
            json_encode(['orphan' => 'orphan.json'], JSON_THROW_ON_ERROR),
        );
        $repo = $this->buildRepository();

        $this->expectException(InvalidProductConfigurationException::class);
        $this->expectExceptionMessage('Product configuration file not found');

        $repo->findAll();
    }

    public function test_returns_empty_list_when_registry_is_empty(): void
    {
        file_put_contents($this->tmpDir . '/all.json', '{}');
        $repo = $this->buildRepository();

        self::assertSame([], $repo->findAll());
    }

    private function buildRepository(): JsonFileProductTypeRepository
    {
        return new JsonFileProductTypeRepository(
            $this->tmpDir,
            new ConfigurableProductTypeFactory(
                new ApplicabilityConstraintFactory(),
                new FeatureValueConstraintFactory(),
            ),
        );
    }

    private function writeFixture(): void
    {
        file_put_contents(
            $this->tmpDir . '/all.json',
            json_encode(['example-product-type' => 'example-product-type.json'], JSON_THROW_ON_ERROR),
        );
        file_put_contents(
            $this->tmpDir . '/example-product-type.json',
            file_get_contents(Resource::file('product-types/example-product-type.json')),
        );
    }
}
