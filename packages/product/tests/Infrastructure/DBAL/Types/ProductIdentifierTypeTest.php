<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\DBAL\Types;

use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\TextualProductIdentifier;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\Exception\InvalidType;
use PHPUnit\Framework\TestCase;

class ProductIdentifierTypeTest extends TestCase
{
    public function test_type_conversion(): void
    {
        $type = new ProductIdentifierType();

        $serialNumber = TextualProductIdentifier::of('test');

        $databaseValue = $type->convertToDatabaseValue($serialNumber, $platform = new PostgreSQLPlatform());
        $phpValue = $type->convertToPHPValue($databaseValue, $platform);

        self::assertEquals($serialNumber, $phpValue);
        self::assertNull($type->convertToPHPValue(null, $platform));
        self::assertNull($type->convertToPHPValue('', $platform));
        self::assertSame($serialNumber, $type->convertToPHPValue($serialNumber, $platform));

        self::assertNull($type->convertToDatabaseValue(null, $platform));

        $this->expectExceptionObject(InvalidType::new($value = new \stdClass(), ProductIdentifierType::TYPE, [ProductIdentifier::class]));
        $type->convertToDatabaseValue($value, $platform);
    }

    public function test_invalid_value_type_conversion(): void
    {
        $type = new ProductIdentifierType();

        $this->expectException(ConversionException::class);
        $type->convertToPHPValue('not-an-object', new PostgreSQLPlatform());
    }
}
