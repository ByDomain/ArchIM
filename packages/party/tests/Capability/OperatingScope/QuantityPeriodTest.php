<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class QuantityPeriodTest extends TestCase
{
    #[Test]
    public function should_have_all_expected_cases(): void
    {
        $cases = QuantityPeriod::cases();
        $names = array_map(static fn(QuantityPeriod $p) => $p->name, $cases);

        self::assertContains('PER_DAY', $names);
        self::assertContains('PER_WEEK', $names);
        self::assertContains('PER_MONTH', $names);
        self::assertContains('PER_YEAR', $names);
        self::assertContains('UNLIMITED', $names);
    }

    #[Test]
    public function should_be_backed_by_string_values_matching_name(): void
    {
        foreach (QuantityPeriod::cases() as $period) {
            self::assertSame($period->name, $period->value);
        }
    }

    #[Test]
    public function should_resolve_from_backing_value(): void
    {
        self::assertSame(QuantityPeriod::PER_DAY, QuantityPeriod::from('PER_DAY'));
        self::assertSame(QuantityPeriod::UNLIMITED, QuantityPeriod::from('UNLIMITED'));
    }
}
