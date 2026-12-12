<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Http;

use ArchIM\Product\ReadModel\DefinitionSummary;
use ArchIM\Product\ReadModel\PublishedVersionRecord;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Symfony\Component\HttpFoundation\Request;

/** Published versions and definitions found, as Product's HTTP API answers them. */
final class ProductJson
{
    /** @return array<string, mixed> */
    public static function version(PublishedVersionRecord $version): array
    {
        return [
            'productId' => (string) $version->definition->id(),
            'kind' => $version->kind->value,
            'versionNumber' => $version->versionNumber,
            'validFrom' => HttpApi::moment($version->validFrom),
            'validTo' => HttpApi::optionalMoment($version->validTo),
            'publishedAt' => HttpApi::moment($version->publishedAt),
            'definition' => DefinitionJson::of($version->definition),
        ];
    }

    /**
     * @param list<PublishedVersionRecord> $versions
     *
     * @return array{versions: list<array<string, mixed>>}
     */
    public static function versions(array $versions): array
    {
        return ['versions' => array_map(self::version(...), $versions)];
    }

    /**
     * @param list<DefinitionSummary> $definitions
     *
     * @return array{definitions: list<array<string, mixed>>}
     */
    public static function definitions(array $definitions): array
    {
        return ['definitions' => array_map(static fn(DefinitionSummary $definition): array => [
            'productId' => (string) $definition->productId,
            'kind' => $definition->kind->value,
            'name' => $definition->name,
            'versionNumber' => $definition->versionNumber,
            'validFrom' => HttpApi::moment($definition->validFrom),
            'validTo' => HttpApi::optionalMoment($definition->validTo),
        ], $definitions)];
    }

    /** The query's parameters, each a single value, read like the fields of a body. */
    public static function query(Request $request): JsonBody
    {
        foreach ($request->query->all() as $parameter => $value) {
            if (!\is_string($value)) {
                throw new MalformedRequest(\sprintf('%s must be a single value', $parameter));
            }
        }

        /** @var array<string, string> $parameters */
        $parameters = $request->query->all();

        return JsonBody::fromFields($parameters);
    }
}
