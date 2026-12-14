<?php

declare(strict_types=1);

namespace ArchIM\Testing\Behat;

use ArchIM\Testing\JsonSchemaContract;

/**
 * `JsonSchemaContract` for Behat contexts and what they call: the same schemas and validation, asserted with
 * `Behat\Assert`, so that a payload not matching its schema says where, under Behat as well.
 */
final class Schemas
{
    /**
     * @param array<string, mixed> $payload as it travels: the decoded JSON
     * @param string               $pointer a part of the schema the payload is checked against, `#/$defs/definition`;
     *                                      the whole schema when empty
     */
    public static function assertMatches(string $schemaFile, array $payload, string $pointer = ''): void
    {
        Assert::assertSame([], JsonSchemaContract::errors($schemaFile, $payload, $pointer), \sprintf('The payload does not match %s%s', basename($schemaFile), $pointer));
    }

    /** @return non-empty-list<array<string, mixed>> */
    public static function examples(string $schemaFile): array
    {
        $examples = JsonSchemaContract::examplesIn($schemaFile);
        if ($examples === []) {
            Assert::fail(basename($schemaFile) . ' must carry at least one example');
        }

        return $examples;
    }
}
