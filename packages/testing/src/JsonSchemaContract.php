<?php

declare(strict_types=1);

namespace ArchIM\Testing;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Helper;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Assert;

/**
 * Contract tests against the JSON Schemas a module keeps for the messages it publishes or accepts
 * (public events, Distributed Bus commands, replies). A schema carries its own `examples`.
 */
final class JsonSchemaContract
{
    /**
     * @param array<string, mixed> $payload as it travels: the decoded JSON
     * @param string               $pointer a part of the schema the payload is checked against, `#/$defs/definition`;
     *                                      the whole schema when empty
     */
    public static function assertMatches(string $schemaFile, array $payload, string $pointer = ''): void
    {
        $errors = self::errors($schemaFile, $payload, $pointer);

        Assert::assertSame([], $errors, \sprintf('The payload does not match %s%s', basename($schemaFile), $pointer));
    }

    /** @param array<string, mixed> $payload */
    public static function assertRejects(string $schemaFile, array $payload, string $pointer = ''): void
    {
        Assert::assertNotSame([], self::errors($schemaFile, $payload, $pointer), \sprintf('%s%s accepts an invalid payload', basename($schemaFile), $pointer));
    }

    /** @return list<array<string, mixed>> */
    public static function examples(string $schemaFile): array
    {
        $examples = self::examplesIn($schemaFile);
        Assert::assertNotSame([], $examples, basename($schemaFile) . ' must carry at least one example');

        return $examples;
    }

    /**
     * The schema's examples, none if it carries none. For a caller asserting with other than PHPUnit's `Assert`, such
     * as a Behat context (`Behat\Schemas`).
     *
     * @return list<array<string, mixed>>
     */
    public static function examplesIn(string $schemaFile): array
    {
        /** @var list<array<string, mixed>> */
        return self::schema($schemaFile)['examples'] ?? [];
    }

    /**
     * Where the payload does not match the schema, none if it does. For a caller asserting with other than PHPUnit's
     * `Assert`, such as a Behat context (`Behat\Schemas`).
     *
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public static function errors(string $schemaFile, array $payload, string $pointer = ''): array
    {
        // relative `$ref`s (for example "issue.json") resolve against the schema's `$id`, served from its directory
        $id = self::schema($schemaFile)['$id'];
        $validator = new Validator();
        $validator->resolver()->registerPrefix(substr($id, 0, strrpos($id, '/') + 1), \dirname(realpath($schemaFile)));
        $result = $validator->validate(Helper::toJSON($payload), $id . $pointer);

        return $result->isValid() ? [] : new ErrorFormatter()->format($result->error());
    }

    /** @return array<string, mixed> */
    private static function schema(string $schemaFile): array
    {
        // read by Behat contexts as well, where PHPUnit's assertions cannot write a failure
        if (!is_file($schemaFile)) {
            throw new \InvalidArgumentException(\sprintf('No schema at %s', $schemaFile));
        }

        return json_decode((string) file_get_contents($schemaFile), true, flags: \JSON_THROW_ON_ERROR);
    }
}
