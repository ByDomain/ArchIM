<?php

declare(strict_types=1);

namespace ArchIM\Product\Feature;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FeatureValueTypeTest extends TestCase
{
    #[Test]
    public function a_decimal_is_kept_as_a_numeric_string(): void
    {
        self::assertSame('12.50', FeatureValueType::DECIMAL->castFrom('12.50'));
        self::assertSame('12.5', FeatureValueType::DECIMAL->castTo(12.5));
        self::assertSame([true, false, false], array_map(FeatureValueType::DECIMAL->isInstance(...), ['12.50', 'twelve', 12.5]));
        self::assertSame('decimal string', FeatureValueType::DECIMAL->typeName());
    }

    #[Test]
    public function every_type_reads_and_writes_its_string_form(): void
    {
        self::assertSame('42', FeatureValueType::TEXT->castTo(42));
        self::assertFalse(FeatureValueType::BOOLEAN->castFrom('maybe'));
        self::assertTrue(FeatureValueType::BOOLEAN->castFrom('true'));
        self::assertSame('2026-03-01', FeatureValueType::DATE->castTo(new \DateTimeImmutable('2026-03-01')));
        self::assertSame(\DateTimeImmutable::class, FeatureValueType::DATE->typeName());
    }
}
