<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Messaging\Contract;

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
    /** @param array<string, mixed> $payload as it travels: the decoded JSON */
    public static function assertMatches(string $schemaFile, array $payload): void
    {
        $errors = self::errors($schemaFile, $payload);

        Assert::assertSame([], $errors, \sprintf('The payload does not match %s', basename($schemaFile)));
    }

    /** @param array<string, mixed> $payload */
    public static function assertRejects(string $schemaFile, array $payload): void
    {
        Assert::assertNotSame([], self::errors($schemaFile, $payload), \sprintf('%s accepts an invalid payload', basename($schemaFile)));
    }

    /** @return list<array<string, mixed>> */
    public static function examples(string $schemaFile): array
    {
        $examples = self::schema($schemaFile)['examples'] ?? [];
        Assert::assertNotSame([], $examples, basename($schemaFile) . ' must carry at least one example');

        return $examples;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private static function errors(string $schemaFile, array $payload): array
    {
        // relative `$ref`s (for example "issue.json") resolve against the schema's `$id`, served from its directory
        $id = self::schema($schemaFile)['$id'];
        $validator = new Validator();
        $validator->resolver()->registerPrefix(substr($id, 0, strrpos($id, '/') + 1), \dirname(realpath($schemaFile)));
        $result = $validator->validate(Helper::toJSON($payload), $id);

        return $result->isValid() ? [] : new ErrorFormatter()->format($result->error());
    }

    /** @return array<string, mixed> */
    private static function schema(string $schemaFile): array
    {
        Assert::assertFileExists($schemaFile);

        return json_decode((string) file_get_contents($schemaFile), true, flags: \JSON_THROW_ON_ERROR);
    }
}
