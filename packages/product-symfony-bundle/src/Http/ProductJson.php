<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Http;

use ArchIM\Product\Infrastructure\Converter\DefinitionShape;
use ArchIM\Product\ReadModel\ComponentRecord;
use ArchIM\Product\ReadModel\DefinitionSummary;
use ArchIM\Product\ReadModel\ProductRelationshipRecord;
use ArchIM\Product\ReadModel\PublishedVersionRecord;
use ArchIM\Product\ReadModel\WhereUsedRecord;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Symfony\Component\HttpFoundation\Request;

/** Published versions, definitions found and the relationships between them, as Product's HTTP API answers them. */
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

    /** @return array<string, mixed> a relationship as it was added, with its validity now (both ends inclusive, null is open) */
    public static function relationship(ProductRelationshipRecord $relationship): array
    {
        return [
            'relationshipId' => (string) $relationship->relationshipId,
            'from' => DefinitionShape::identifier($relationship->from),
            'type' => $relationship->type->value,
            'to' => DefinitionShape::identifier($relationship->to),
            'symmetric' => $relationship->type->isSymmetric(),
            'quantity' => $relationship->quantity?->toArray(),
            'validFrom' => HttpApi::optionalMoment($relationship->validFrom),
            'validTo' => HttpApi::optionalMoment($relationship->validTo),
        ];
    }

    /**
     * @param list<ComponentRecord> $components
     *
     * @return array{components: list<array<string, mixed>>}
     */
    public static function components(array $components): array
    {
        return ['components' => array_map(static fn(ComponentRecord $component): array => [
            'component' => DefinitionShape::identifier($component->component),
            'assembly' => DefinitionShape::identifier($component->assembly),
            'level' => $component->level,
            'quantity' => $component->quantity->toArray(),
            'totalQuantity' => $component->totalQuantity->toArray(),
        ], $components)];
    }

    /**
     * @param list<WhereUsedRecord> $assemblies
     *
     * @return array{assemblies: list<array<string, mixed>>}
     */
    public static function whereUsed(array $assemblies): array
    {
        return ['assemblies' => array_map(static fn(WhereUsedRecord $used): array => [
            'assembly' => DefinitionShape::identifier($used->assembly),
            'component' => DefinitionShape::identifier($used->component),
            'level' => $used->level,
            'quantity' => $used->quantity->toArray(),
        ], $assemblies)];
    }

    /**
     * @param list<ProductRelationshipRecord> $relationships
     *
     * @return array{relationships: list<array<string, mixed>>}
     */
    public static function related(array $relationships): array
    {
        return ['relationships' => array_map(self::relationship(...), $relationships)];
    }

    /** A flag of the query: `true` or `false`, false when it is not given. */
    public static function flag(JsonBody $query, string $parameter): bool
    {
        return match ($query->optionalString($parameter)) {
            null, 'false' => false,
            'true' => true,
            default => throw new MalformedRequest(\sprintf('%s must be true or false', $parameter)),
        };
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
