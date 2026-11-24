<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Fixtures;

final class Resource
{
    public static function file(string $relativePath): string
    {
        $path = __DIR__ . '/resources/' . ltrim($relativePath, '/');
        if (!is_file($path)) {
            throw new \RuntimeException(\sprintf('Test resource "%s" not found.', $relativePath));
        }

        return $path;
    }

    /** @return array<string, mixed> */
    public static function jsonContent(string $relativePath): array
    {
        return json_decode((string) file_get_contents(self::file($relativePath)), true, flags: \JSON_THROW_ON_ERROR);
    }
}
