<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\Repository;

use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\ProductTrackingStrategy;
use ByDomain\ArchIM\Product\ProductType;
use ByDomain\ArchIM\Product\ProductTypeFactory\ConfigurableProductTypeFactory;
use ByDomain\ArchIM\Product\ProductTypeRepository;

final class JsonFileProductTypeRepository implements ProductTypeRepository
{
    /** @var null|array<string, ProductType> */
    private ?array $cache = null;

    public function __construct(
        private readonly string $productTypeConfigDir,
        private readonly ConfigurableProductTypeFactory $factory,
    ) {}

    public function findById(ProductIdentifier $id): ?ProductType
    {
        return $this->all()[(string) $id] ?? null;
    }

    public function findByIdValue(string $idValue): ?ProductType
    {
        return $this->all()[$idValue] ?? null;
    }

    public function findAll(): array
    {
        return array_values($this->all());
    }

    public function findByTrackingStrategy(ProductTrackingStrategy $strategy): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn(ProductType $pt) => $strategy === $pt->trackingStrategy(),
        ));
    }

    public function save(ProductType $productType): void
    {
        throw new \LogicException('JsonFileProductTypeRepository is read-only.');
    }

    public function remove(ProductIdentifier $id): void
    {
        throw new \LogicException('JsonFileProductTypeRepository is read-only.');
    }

    /** @return array<string, ProductType> */
    private function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $registryPath = $this->productTypeConfigDir . '/all.json';
        if (!is_file($registryPath)) {
            throw InvalidProductConfigurationException::registryNotFound($registryPath);
        }

        $index = json_decode(
            (string) file_get_contents($registryPath),
            associative: true,
            flags: JSON_THROW_ON_ERROR,
        );

        $this->cache = [];
        foreach ($index as $filename) {
            $filePath = $this->productTypeConfigDir . '/' . $filename;
            if (!is_file($filePath)) {
                throw InvalidProductConfigurationException::fileNotFound($filePath);
            }

            $config = json_decode(
                (string) file_get_contents($filePath),
                associative: true,
                flags: JSON_THROW_ON_ERROR,
            );
            $productType = $this->factory->create($config);
            $this->cache[(string) $productType->id()] = $productType;
        }

        return $this->cache;
    }
}
