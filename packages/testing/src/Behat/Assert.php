<?php

declare(strict_types=1);

namespace ArchIM\Testing\Behat;

use SebastianBergmann\Comparator\ComparisonFailure;
use SebastianBergmann\Comparator\Factory;
use SebastianBergmann\Exporter\Exporter;

/**
 * The assertions of Behat contexts, named as PHPUnit's. PHPUnit's own `Assert` writes the message of a failure with
 * the configuration its runner registers, so under Behat a failing assertion ends in a `TypeError` of that registry
 * instead of saying what failed. These write it with the libraries PHPUnit writes it with, sebastian/exporter and
 * sebastian/comparator, through their public API: the values, and a diff of what differs.
 */
final class Assert
{
    /**
     * @template ExpectedType
     *
     * @param ExpectedType $expected
     *
     * @phpstan-assert =ExpectedType $actual
     */
    public static function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected === $actual) {
            return;
        }
        $exporter = new Exporter();
        $failure = new ComparisonFailure($expected, $actual, $exporter->export($expected), $exporter->export($actual), 'Failed asserting that two values are identical.');

        throw new ExpectationFailed(self::message($message, $failure->toString()));
    }

    public static function assertEquals(mixed $expected, mixed $actual, string $message = ''): void
    {
        self::equal($expected, $actual, $message, false);
    }

    /** Equal once arrays are sorted, at every level. */
    public static function assertEqualsCanonicalizing(mixed $expected, mixed $actual, string $message = ''): void
    {
        self::equal($expected, $actual, $message, true);
    }

    /** @param \Countable|iterable<mixed> $haystack */
    public static function assertCount(int $expectedCount, \Countable|iterable $haystack, string $message = ''): void
    {
        $count = is_countable($haystack) ? \count($haystack) : iterator_count($haystack);
        if ($count !== $expectedCount) {
            self::fail(self::message($message, \sprintf('Failed asserting that actual size %d matches expected size %d.', $count, $expectedCount)));
        }
    }

    /** @phpstan-assert array<mixed> $actual */
    public static function assertIsArray(mixed $actual, string $message = ''): void
    {
        if (!\is_array($actual)) {
            self::failedThat($actual, 'is of type array', $message);
        }
    }

    /** @phpstan-assert string $actual */
    public static function assertIsString(mixed $actual, string $message = ''): void
    {
        if (!\is_string($actual)) {
            self::failedThat($actual, 'is of type string', $message);
        }
    }

    /** @phpstan-assert object $actual */
    public static function assertIsObject(mixed $actual, string $message = ''): void
    {
        if (!\is_object($actual)) {
            self::failedThat($actual, 'is of type object', $message);
        }
    }

    /** @phpstan-assert !null $actual */
    public static function assertNotNull(mixed $actual, string $message = ''): void
    {
        if ($actual === null) {
            self::failedThat($actual, 'is not null', $message);
        }
    }

    /** @phpstan-assert true $condition */
    public static function assertTrue(mixed $condition, string $message = ''): void
    {
        if ($condition !== true) {
            self::failedThat($condition, 'is true', $message);
        }
    }

    /** @phpstan-assert false $condition */
    public static function assertFalse(mixed $condition, string $message = ''): void
    {
        if ($condition !== false) {
            self::failedThat($condition, 'is false', $message);
        }
    }

    /** @param array<mixed> $array */
    public static function assertArrayHasKey(int|string $key, array $array, string $message = ''): void
    {
        if (!\array_key_exists($key, $array)) {
            self::failedThat($array, \sprintf('has the key %s', new Exporter()->export($key)), $message);
        }
    }

    /** @param array<mixed> $array */
    public static function assertArrayNotHasKey(int|string $key, array $array, string $message = ''): void
    {
        if (\array_key_exists($key, $array)) {
            self::failedThat($array, \sprintf('does not have the key %s', new Exporter()->export($key)), $message);
        }
    }

    public static function assertStringContainsString(string $needle, string $haystack, string $message = ''): void
    {
        if (!str_contains($haystack, $needle)) {
            self::failedThat($haystack, \sprintf('contains %s', new Exporter()->export($needle)), $message);
        }
    }

    public static function assertLessThan(int|float $maximum, int|float $actual, string $message = ''): void
    {
        if (!($actual < $maximum)) {
            self::failedThat($actual, \sprintf('is less than %s', new Exporter()->export($maximum)), $message);
        }
    }

    public static function fail(string $message = ''): never
    {
        throw new ExpectationFailed($message);
    }

    private static function equal(mixed $expected, mixed $actual, string $message, bool $canonicalize): void
    {
        try {
            Factory::getInstance()->getComparatorFor($expected, $actual)->assertEquals($expected, $actual, 0.0, $canonicalize);
        } catch (ComparisonFailure $failure) {
            throw new ExpectationFailed(self::message($message, $failure->toString()), previous: $failure);
        }
    }

    private static function failedThat(mixed $actual, string $what, string $message): never
    {
        self::fail(self::message($message, \sprintf('Failed asserting that %s %s.', new Exporter()->export($actual), $what)));
    }

    /** The context's own message first, as PHPUnit puts it. */
    private static function message(string $message, string $failure): string
    {
        return $message === '' ? $failure : $message . "\n" . $failure;
    }
}
