<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability\OperatingScope;

/**
 * The lists of an operating scope (locations, products, days of the week, …) are sets: the same items in another order
 * are the same scope.
 *
 * @internal
 */
final class SetOf
{
    /**
     * @param list<int|string> $one
     * @param list<int|string> $other
     */
    public static function same(array $one, array $other): bool
    {
        sort($one);
        sort($other);

        return $one === $other;
    }
}
