<?php

declare(strict_types=1);

namespace ArchIM\Testing\Behat;

use PHPUnit\Framework\TestCase;

final class SchemasTest extends TestCase
{
    private const string PEN = __DIR__ . '/schema/pen.json';

    public function test_a_payload_matching_its_schema_passes(): void
    {
        Schemas::assertMatches(self::PEN, ['name' => 'Pen P-100']);

        $this->addToAssertionCount(1);
    }

    public function test_a_payload_is_checked_against_the_part_of_the_schema_pointed_at(): void
    {
        Schemas::assertMatches(self::PEN, ['length' => 110], '#/$defs/refill');

        $this->expectException(ExpectationFailed::class);
        $this->expectExceptionMessage('The payload does not match pen.json#/$defs/refill');

        Schemas::assertMatches(self::PEN, ['name' => 'Pen P-100'], '#/$defs/refill');
    }

    public function test_a_payload_not_matching_its_schema_says_where(): void
    {
        try {
            Schemas::assertMatches(self::PEN, ['name' => 100]);
        } catch (ExpectationFailed $failure) {
            self::assertStringStartsWith("The payload does not match pen.json\nFailed asserting that two values are identical.", $failure->getMessage());
            self::assertStringContainsString("'/name' => Array", $failure->getMessage());
            self::assertStringContainsString('The data (integer) must match the type: string', $failure->getMessage());

            return;
        }

        self::fail('The payload was accepted');
    }

    public function test_the_examples_of_a_schema_are_read(): void
    {
        self::assertSame([['name' => 'Pen P-100']], Schemas::examples(self::PEN));
    }

    public function test_a_schema_without_examples_has_none_to_give(): void
    {
        $this->expectException(ExpectationFailed::class);
        $this->expectExceptionMessage('without-examples.json must carry at least one example');

        Schemas::examples(__DIR__ . '/schema/without-examples.json');
    }

    public function test_a_schema_that_is_not_there_is_named(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No schema at ' . __DIR__ . '/schema/none.json');

        Schemas::assertMatches(__DIR__ . '/schema/none.json', []);
    }
}
