<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

interface ProductTypeRepository
{
    public function save(ProductType $productType): void;

    public function findById(ProductIdentifier $id): ?ProductType;

    public function findByIdValue(string $idValue): ?ProductType;

    /** @return ProductType[] */
    public function findAll(): array;

    /** @return ProductType[] */
    public function findByTrackingStrategy(ProductTrackingStrategy $strategy): array;

    public function remove(ProductIdentifier $id): void;
}
