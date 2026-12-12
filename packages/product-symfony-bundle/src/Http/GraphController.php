<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Http;

use ArchIM\Product\ReadModel\FindComponents;
use ArchIM\Product\ReadModel\FindRelatedProducts;
use ArchIM\Product\ReadModel\FindWhereUsed;
use ArchIM\Product\ReadModel\ProductQueriesGateway;
use ArchIM\Product\Relationship\ProductRelationshipType;
use ArchIM\ProductSymfonyBundle\Security\ProductPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** The graph of a definition's relationships at a moment (`validAt`, now unless given). */
final readonly class GraphController
{
    public function __construct(
        private ProductQueriesGateway $queries,
        private Definitions $definitions,
    ) {}

    /**
     * `GET /product/v1/definitions/{productId}/components`: what the product consists of, its direct components or,
     * `exploded`, down to the last level, each assembly followed by its components.
     */
    #[IsGranted(ProductPermissions::VIEW)]
    public function components(string $productId, Request $request): JsonResponse
    {
        $id = $this->definitions->existing($productId);
        $query = JsonBody::ofQuery($request);

        return new JsonResponse(ProductJson::components($this->queries->components(new FindComponents(
            $id,
            ProductJson::flag($query, 'exploded'),
            $query->optionalMoment('validAt') ?? $this->definitions->now(),
        ))));
    }

    /** `GET /product/v1/definitions/{productId}/where-used`: the assemblies using it, directly or, `transitive`, up to the top. */
    #[IsGranted(ProductPermissions::VIEW)]
    public function whereUsed(string $productId, Request $request): JsonResponse
    {
        $id = $this->definitions->existing($productId);
        $query = JsonBody::ofQuery($request);

        return new JsonResponse(ProductJson::whereUsed($this->queries->whereUsed(new FindWhereUsed(
            $id,
            ProductJson::flag($query, 'transitive'),
            $query->optionalMoment('validAt') ?? $this->definitions->now(),
        ))));
    }

    /** `GET /product/v1/definitions/{productId}/related`: its relationships going out (symmetric ones from either side), of `type` when given. */
    #[IsGranted(ProductPermissions::VIEW)]
    public function related(string $productId, Request $request): JsonResponse
    {
        $id = $this->definitions->existing($productId);
        $query = JsonBody::ofQuery($request);
        $type = $query->optionalString('type');

        return new JsonResponse(ProductJson::related($this->queries->relatedProducts(new FindRelatedProducts(
            $id,
            $type === null ? null : (ProductRelationshipType::tryFrom($type) ?? throw new MalformedRequest(\sprintf(
                'Unknown type of a relationship %s; it is one of %s',
                $type,
                implode(', ', array_column(ProductRelationshipType::cases(), 'value')),
            ))),
            $query->optionalMoment('validAt') ?? $this->definitions->now(),
        ))));
    }
}
