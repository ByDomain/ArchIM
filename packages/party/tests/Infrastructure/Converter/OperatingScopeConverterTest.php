<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure\Converter;

use ArchIM\Party\Capability\OperatingScope\LocationScope;
use ArchIM\Party\Capability\OperatingScope\OperatingScope;
use ArchIM\Party\Capability\OperatingScope\ProductScope;
use ArchIM\Party\Capability\OperatingScope\ProtocolScope;
use ArchIM\Party\Capability\OperatingScope\QuantityScope;
use ArchIM\Party\Capability\OperatingScope\ResourceScope;
use ArchIM\Party\Capability\OperatingScope\SkillLevelScope;
use ArchIM\Party\Capability\OperatingScope\TechnologyScope;
use ArchIM\Party\Capability\OperatingScope\TemporalProductScope;
use ArchIM\Party\Capability\OperatingScope\TemporalScope;
use ArchIM\Party\Capability\OperatingScope\TemporalTechnologyScope;
use ArchIM\Validity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class OperatingScopeConverterTest extends TestCase
{
    #[Test]
    #[DataProvider('scopes')]
    public function should_round_trip_scope(OperatingScope $original): void
    {
        $converter = new OperatingScopeConverter();
        $encoded = $converter->convertFrom($original);
        $decoded = $converter->convertTo($encoded);

        self::assertEquals($original, $decoded);
    }

    #[Test]
    #[DataProvider('scopes')]
    public function should_emit_discriminator_in_encoded_form(OperatingScope $scope): void
    {
        $converter = new OperatingScopeConverter();
        $encoded = $converter->convertFrom($scope);

        self::assertSame($scope->scopeType(), $encoded['scopeType']);
        self::assertArrayHasKey('data', $encoded);
    }

    /**
     * @return iterable<string, array{OperatingScope}>
     */
    public static function scopes(): iterable
    {
        yield 'Location' => [LocationScope::of('Warsaw', 'Krakow')];

        yield 'Product' => [ProductScope::of('dairy', 'meat')];

        yield 'Protocol' => [ProtocolScope::of('ADR', 'ISO9001')];

        yield 'Quantity bounded' => [QuantityScope::maxPerDay(20)];

        yield 'Quantity unlimited' => [QuantityScope::unlimited()];

        yield 'Resource' => [ResourceScope::vehicles('truck', 'van')];

        yield 'SkillLevel senior' => [SkillLevelScope::senior()];

        yield 'SkillLevel custom' => [new SkillLevelScope('Architect', 5)];

        yield 'Technology' => [TechnologyScope::of('freezing', 'canning')];

        yield 'Temporal always' => [TemporalScope::always()];

        yield 'Temporal working hours' => [TemporalScope::workingHours()];

        $validity = Validity::between(new \DateTimeImmutable('@1767225600'), new \DateTimeImmutable('@1798761600'));

        yield 'Temporal product' => [TemporalProductScope::of('dairy-2026', $validity)];

        yield 'Temporal technology' => [TemporalTechnologyScope::of('freezing-2026', $validity)];
    }

    #[Test]
    public function should_throw_on_unknown_discriminator_during_decode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new OperatingScopeConverter()->convertTo(['scopeType' => 'NOT_A_REAL_SCOPE', 'data' => []]);
    }
}
