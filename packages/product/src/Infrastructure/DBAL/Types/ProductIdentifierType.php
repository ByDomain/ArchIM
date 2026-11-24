<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\DBAL\Types;

use ByDomain\ArchIM\Product\Infrastructure\Converter\ProductIdentifierConverter;
use ByDomain\ArchIM\Product\ProductIdentifier;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\JsonType;

class ProductIdentifierType extends JsonType
{
    final public const string TYPE = 'product_identifier';

    public function convertToPHPValue($value, AbstractPlatform $platform): ?ProductIdentifier
    {
        if (empty($value) || $value === '[]') {
            return null;
        }

        if ($value instanceof ProductIdentifier) {
            return $value;
        }

        try {
            $decoded = parent::convertToPHPValue($value, $platform);

            return new ProductIdentifierConverter()->convertTo($decoded);
        } catch (\Throwable $e) {
            throw ValueNotConvertible::new($value, ProductIdentifier::class, $e->getMessage(), $e);
        }
    }

    public function convertToDatabaseValue($value, AbstractPlatform $platform): ?string
    {
        if (empty($value)) {
            return null;
        }

        if ($value instanceof ProductIdentifier) {
            $converted = new ProductIdentifierConverter()->convertFrom($value);

            return parent::convertToDatabaseValue($converted, $platform);
        }

        throw InvalidType::new($value, self::TYPE, [ProductIdentifier::class]);
    }
}
