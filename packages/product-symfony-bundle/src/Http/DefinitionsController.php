<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Http;

use ArchIM\Product\ProductKind;
use ArchIM\Product\ReadModel\FindDefinitionsValidAt;
use ArchIM\Product\ReadModel\FindVersionValidAt;
use ArchIM\Product\ReadModel\ProductQueriesGateway;
use ArchIM\Product\ReadModel\PublishedVersionRecord;
use ArchIM\ProductSymfonyBundle\Security\ProductPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The published versions of definitions, from Product's read model: definitions found by what is valid at a moment,
 * the version of a definition valid at a moment, and all its versions.
 */
final readonly class DefinitionsController
{
    public const int DEFAULT_LIMIT = 50;
    public const int MAX_LIMIT = 100;

    public function __construct(
        private ProductQueriesGateway $queries,
        private Definitions $definitions,
    ) {}

    /** `GET /product/v1/definitions`: definitions with a version valid at `validAt` (now unless given), by name. */
    #[IsGranted(ProductPermissions::VIEW)]
    public function search(Request $request): JsonResponse
    {
        $query = JsonBody::ofQuery($request);
        $kind = $query->optionalString('kind');

        return new JsonResponse(ProductJson::definitions($this->queries->definitionsValidAt(new FindDefinitionsValidAt(
            $query->optionalMoment('validAt') ?? $this->definitions->now(),
            $kind === null ? null : (ProductKind::tryFrom($kind) ?? throw new MalformedRequest(\sprintf('Unknown kind %s; the kinds are PRODUCT_TYPE, PACKAGE_TYPE', $kind))),
            $query->optionalString('name'),
            self::limit($query->optionalString('limit')),
        ))));
    }

    /** `GET /product/v1/definitions/{productId}`: the version valid at `validAt`, now unless given. */
    #[IsGranted(ProductPermissions::VIEW)]
    public function definition(string $productId, Request $request): JsonResponse
    {
        $id = Definitions::identifier($productId);
        $at = JsonBody::ofQuery($request)->optionalMoment('validAt') ?? $this->definitions->now();
        $version = $this->queries->versionValidAt(new FindVersionValidAt($id, $at))
            ?? throw new NotFoundHttpException(\sprintf('No version of definition %s is valid at %s', $id, HttpApi::moment($at)));

        return new JsonResponse(ProductJson::version($version));
    }

    /** `GET /product/v1/definitions/{productId}/versions`: every published version, oldest first. */
    #[IsGranted(ProductPermissions::VIEW)]
    public function versions(string $productId): JsonResponse
    {
        $id = $this->definitions->existing($productId);

        return new JsonResponse(ProductJson::versions($this->queries->versions($id)));
    }

    /** `GET /product/v1/definitions/{productId}/versions/{versionNumber}`. */
    #[IsGranted(ProductPermissions::VIEW)]
    public function version(string $productId, int $versionNumber): JsonResponse
    {
        $id = Definitions::identifier($productId);
        $version = array_find($this->queries->versions($id), static fn(PublishedVersionRecord $version): bool => $version->versionNumber === $versionNumber)
            ?? throw new NotFoundHttpException(\sprintf('Definition %s has no version %d', $id, $versionNumber));

        return new JsonResponse(ProductJson::version($version));
    }

    private static function limit(?string $limit): int
    {
        if ($limit === null) {
            return self::DEFAULT_LIMIT;
        }
        if (preg_match('/^[1-9][0-9]{0,2}$/', $limit) !== 1 || (int) $limit > self::MAX_LIMIT) {
            throw new MalformedRequest(\sprintf('limit must be a whole number from 1 to %d', self::MAX_LIMIT));
        }

        return (int) $limit;
    }
}
