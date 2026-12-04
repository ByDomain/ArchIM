<?php

declare(strict_types=1);

namespace ArchIM\Product\Applicability;

use Assert\Assertion;

/**
 * A number of an applicability constraint, or of the context it is checked against, written as a decimal string
 * (`-12.5`) and compared exactly, whatever the number of its decimal places.
 *
 * @internal
 */
final class DecimalNumber
{
    public const string PATTERN = '/^-?[0-9]+(\.[0-9]+)?$/D';

    public static function assert(string $number, string $what): void
    {
        Assertion::regex($number, self::PATTERN, \sprintf('%s is a decimal number such as -12.5, got "%s"', $what, $number));
    }

    public static function is(?string $value): bool
    {
        return $value !== null && preg_match(self::PATTERN, $value) === 1;
    }

    /** @return int -1, 0 or 1 */
    public static function compare(string $left, string $right): int
    {
        return bccomp($left, $right, max(self::decimalPlaces($left), self::decimalPlaces($right)));
    }

    private static function decimalPlaces(string $number): int
    {
        $point = strpos($number, '.');

        return $point === false ? 0 : \strlen($number) - $point - 1;
    }
}
