<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability\OperatingScope;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The lists of a scope are sets: each item once, and the same items in another order are the same scope. */
final class SetsOfAScopeTest extends TestCase
{
    /** @return iterable<string, array{\Closure(list<string>): OperatingScope, \Closure(OperatingScope): list<int|string>}> */
    public static function scopes(): iterable
    {
        yield 'locations' => [static fn(array $items): OperatingScope => new LocationScope($items), static fn(LocationScope $scope): array => $scope->locations];
        yield 'products' => [static fn(array $items): OperatingScope => new ProductScope($items), static fn(ProductScope $scope): array => $scope->products];
        yield 'protocols' => [static fn(array $items): OperatingScope => new ProtocolScope($items), static fn(ProtocolScope $scope): array => $scope->protocols];
        yield 'resources' => [static fn(array $items): OperatingScope => new ResourceScope($items), static fn(ResourceScope $scope): array => $scope->resources];
        yield 'technologies' => [static fn(array $items): OperatingScope => new TechnologyScope($items), static fn(TechnologyScope $scope): array => $scope->technologies];
        yield 'days of the week' => [static fn(array $items): OperatingScope => new TemporalScope(array_map(intval(...), $items), '08:00', '16:00'), static fn(TemporalScope $scope): array => $scope->days];
    }

    /**
     * @param \Closure(list<string>): OperatingScope         $scope
     * @param \Closure(OperatingScope): list<int|string> $items
     */
    #[Test]
    #[DataProvider('scopes')]
    public function a_scope_holds_each_item_once_and_equals_itself_in_another_order(\Closure $scope, \Closure $items): void
    {
        $held = $scope(['3', '3', '1', '3']);

        self::assertEquals([0 => '3', 1 => '1'], $items($held), 'each once, in the order first given');
        self::assertTrue($held->equals($scope(['1', '3'])));
        self::assertTrue($scope(['1', '3'])->equals($held));
        self::assertFalse($held->equals($scope(['1', '2'])));
    }
}
