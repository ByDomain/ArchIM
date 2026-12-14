<?php

declare(strict_types=1);

namespace ArchIM\Testing\Behat;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AssertTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): void}> */
    public static function holding(): iterable
    {
        yield 'same' => [static fn() => Assert::assertSame(['a' => 1], ['a' => 1])];
        yield 'equal' => [static fn() => Assert::assertEquals(['a' => 1.0], ['a' => 1])];
        yield 'equal once sorted' => [static fn() => Assert::assertEqualsCanonicalizing([2, 1], [1, 2])];
        yield 'counted' => [static fn() => Assert::assertCount(2, [1, 2])];
        yield 'an array' => [static fn() => Assert::assertIsArray([])];
        yield 'a string' => [static fn() => Assert::assertIsString('')];
        yield 'an object' => [static fn() => Assert::assertIsObject(new \stdClass())];
        yield 'not null' => [static fn() => Assert::assertNotNull(0)];
        yield 'true' => [static fn() => Assert::assertTrue(true)];
        yield 'false' => [static fn() => Assert::assertFalse(false)];
        yield 'with the key' => [static fn() => Assert::assertArrayHasKey('a', ['a' => null])];
        yield 'without the key' => [static fn() => Assert::assertArrayNotHasKey('b', ['a' => 1])];
        yield 'containing' => [static fn() => Assert::assertStringContainsString('ell', 'hello')];
        yield 'less' => [static fn() => Assert::assertLessThan(2, 1)];
    }

    /** @param \Closure(): void $assertion */
    #[DataProvider('holding')]
    public function test_an_assertion_that_holds_passes(\Closure $assertion): void
    {
        $assertion();

        $this->addToAssertionCount(1);
    }

    /** @return iterable<string, array{\Closure(): void, string}> */
    public static function failing(): iterable
    {
        yield 'not the same' => [static fn() => Assert::assertSame(201, 422, '{"detail":"refused"}'), <<<'TEXT'
            {"detail":"refused"}
            Failed asserting that two values are identical.
            --- Expected
            +++ Actual
            @@ @@
            -201
            +422
            TEXT];
        yield 'equal, not the same' => [static fn() => Assert::assertSame(1, '1'), <<<'TEXT'
            Failed asserting that two values are identical.
            --- Expected
            +++ Actual
            @@ @@
            -1
            +'1'
            TEXT];
        yield 'not equal' => [static fn() => Assert::assertEquals(['name' => 'Pen'], ['name' => 'Pencil']), <<<'TEXT'
            Failed asserting that two arrays are equal.
            --- Expected
            +++ Actual
            @@ @@
             Array (
            -    'name' => 'Pen'
            +    'name' => 'Pencil'
             )
            TEXT];
        yield 'another count' => [static fn() => Assert::assertCount(2, [1]), 'Failed asserting that actual size 1 matches expected size 2.'];
        yield 'not an array' => [static fn() => Assert::assertIsArray('x', 'the body'), "the body\nFailed asserting that 'x' is of type array."];
        yield 'not a string' => [static fn() => Assert::assertIsString(1), 'Failed asserting that 1 is of type string.'];
        yield 'not an object' => [static fn() => Assert::assertIsObject([]), 'Failed asserting that Array &0 [] is of type object.'];
        yield 'null' => [static fn() => Assert::assertNotNull(null), 'Failed asserting that null is not null.'];
        yield 'not true' => [static fn() => Assert::assertTrue(1), 'Failed asserting that 1 is true.'];
        yield 'not false' => [static fn() => Assert::assertFalse(0), 'Failed asserting that 0 is false.'];
        yield 'without the key' => [static fn() => Assert::assertArrayHasKey('b', ['a' => 1]), "Failed asserting that Array &0 [\n    'a' => 1,\n] has the key 'b'."];
        yield 'with the key' => [static fn() => Assert::assertArrayNotHasKey('a', ['a' => 1]), "Failed asserting that Array &0 [\n    'a' => 1,\n] does not have the key 'a'."];
        yield 'not containing' => [static fn() => Assert::assertStringContainsString('x', 'hello'), "Failed asserting that 'hello' contains 'x'."];
        yield 'not less' => [static fn() => Assert::assertLessThan(1, 1), 'Failed asserting that 1 is less than 1.'];
        yield 'failed' => [static fn() => Assert::fail('No request was sent'), 'No request was sent'];
    }

    /** @param \Closure(): void $assertion */
    #[DataProvider('failing')]
    public function test_a_failing_assertion_says_what_was_expected_and_found(\Closure $assertion, string $message): void
    {
        try {
            $assertion();
        } catch (ExpectationFailed $failure) {
            self::assertSame($message, rtrim($failure->getMessage()));

            return;
        }

        self::fail('The assertion did not fail');
    }

    /** Sorted at every level before comparing; how the diff shows an array is sebastian/comparator's, by version. */
    public function test_arrays_equal_once_sorted_differ_in_what_is_not_shared(): void
    {
        try {
            Assert::assertEqualsCanonicalizing([1, 2], [3, 1], 'the roles');
        } catch (ExpectationFailed $failure) {
            self::assertStringStartsWith("the roles\nFailed asserting that two arrays are equal.\n--- Expected\n+++ Actual\n", $failure->getMessage());
            self::assertMatchesRegularExpression('/^-.*2$/m', $failure->getMessage());
            self::assertMatchesRegularExpression('/^\+.*3$/m', $failure->getMessage());

            return;
        }

        self::fail('The assertion did not fail');
    }

    /**
     * Behat runs the assertions with no PHPUnit runner, so with none of the configuration PHPUnit's own assertions
     * write their failures with: a process of its own shows they need none.
     */
    public function test_a_failure_is_written_without_phpunit_runner(): void
    {
        $script = \sprintf(
            '<?php require %s; try { %s::assertSame(201, 422, "the body"); } catch (%s $failure) { echo $failure->getMessage(); }',
            var_export(\dirname(__DIR__, 4) . '/vendor/autoload.php', true),
            Assert::class,
            ExpectationFailed::class,
        );
        $file = tempnam(sys_get_temp_dir(), 'archim-assert');
        self::assertIsString($file);
        file_put_contents($file, $script);
        try {
            exec(\sprintf('%s %s 2>&1', escapeshellarg(\PHP_BINARY), escapeshellarg($file)), $output, $status);
        } finally {
            unlink($file);
        }

        self::assertSame(0, $status, implode("\n", $output));
        self::assertSame(['the body', 'Failed asserting that two values are identical.', '--- Expected', '+++ Actual', '@@ @@', '-201', '+422'], $output);
    }
}
