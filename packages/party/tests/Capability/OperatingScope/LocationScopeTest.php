<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability\OperatingScope;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class LocationScopeTest extends TestCase
{
    #[Test]
    public function should_expose_scope_type_constant(): void
    {
        self::assertSame('LOCATION', LocationScope::of('Warsaw')->scopeType());
    }

    #[Test]
    public function should_throw_when_locations_empty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new LocationScope([]);
    }

    #[Test]
    public function should_satisfy_requirement_when_all_requested_locations_covered(): void
    {
        $owned = LocationScope::of('Warsaw', 'Krakow', 'Gdansk');
        $required = LocationScope::of('Warsaw', 'Krakow');

        self::assertTrue($owned->satisfies($required));
    }

    #[Test]
    public function should_not_satisfy_requirement_when_any_requested_location_missing(): void
    {
        $owned = LocationScope::of('Warsaw', 'Krakow');
        $required = LocationScope::of('Warsaw', 'Poznan');

        self::assertFalse($owned->satisfies($required));
    }

    #[Test]
    public function should_not_satisfy_different_scope_type(): void
    {
        self::assertFalse(LocationScope::of('Warsaw')->satisfies(ProductScope::of('dairy')));
    }

    #[Test]
    public function should_include_known_location(): void
    {
        self::assertTrue(LocationScope::of('Warsaw', 'Krakow')->includes('Warsaw'));
        self::assertFalse(LocationScope::of('Warsaw', 'Krakow')->includes('Berlin'));
    }

    #[Test]
    public function should_expand_with_additional_locations_deduped(): void
    {
        $expanded = LocationScope::of('Warsaw')->expandWith('Warsaw', 'Krakow');

        self::assertSame(['Warsaw', 'Krakow'], $expanded->locations);
        self::assertSame(['Warsaw', 'Gdansk'], LocationScope::of('Warsaw')->expandWith('Gdansk')->locations, 'the locations it had are kept');
    }

    #[Test]
    public function should_create_from_array(): void
    {
        $scope = LocationScope::fromArray(['Warsaw', 'Krakow']);

        self::assertSame(['Warsaw', 'Krakow'], $scope->locations);
    }

    #[Test]
    public function should_equal_when_locations_match_in_order(): void
    {
        self::assertTrue(LocationScope::of('Warsaw', 'Krakow')->equals(LocationScope::of('Warsaw', 'Krakow')));
    }

    #[Test]
    public function should_not_equal_when_locations_differ(): void
    {
        self::assertFalse(LocationScope::of('Warsaw')->equals(LocationScope::of('Krakow')));
    }

    #[Test]
    public function should_not_equal_different_scope_type(): void
    {
        self::assertFalse(LocationScope::of('Warsaw')->equals(ProductScope::of('dairy')));
    }
}
