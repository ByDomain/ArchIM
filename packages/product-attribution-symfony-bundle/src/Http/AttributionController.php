<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle\Http;

use ArchIM\ProductAttribution\ReadModel\FindPartiesOfComponents;
use ArchIM\ProductAttribution\ReadModel\FindPartiesOfProduct;
use ArchIM\ProductAttribution\ReadModel\FindProductsOfParty;
use ArchIM\ProductAttribution\ReadModel\ProductAttributionQueriesGateway;
use ArchIM\ProductAttributionSymfonyBundle\Security\ProductAttributionPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Who stands behind what at a moment (`validAt`, now unless given), in a role when the query names one. A product or
 * party Product attribution holds no link of has none: the answer is empty, not `404`, as the module knows products
 * and parties only from their owners' events.
 */
final readonly class AttributionController
{
    public function __construct(
        private ProductAttributionQueriesGateway $queries,
        private Links $links,
    ) {}

    /** `GET /product-attribution/v1/products/{productId}/parties`: the parties behind the product, by role, then party. */
    #[IsGranted(ProductAttributionPermissions::VIEW)]
    public function partiesOfProduct(string $productId, Request $request): JsonResponse
    {
        $query = JsonBody::ofQuery($request);

        return new JsonResponse(ProductAttributionJson::links($this->queries->partiesOf(new FindPartiesOfProduct(
            Links::product($productId),
            ProductAttributionJson::optionalRole($query),
            $query->optionalMoment('validAt') ?? $this->links->now(),
        ))));
    }

    /**
     * `GET /product-attribution/v1/products/{productId}/components/parties`: the parties behind the components of the
     * assembly down to the last level, as Product attribution knows its compositions, depth first.
     */
    #[IsGranted(ProductAttributionPermissions::VIEW)]
    public function partiesOfComponents(string $productId, Request $request): JsonResponse
    {
        $query = JsonBody::ofQuery($request);

        return new JsonResponse(ProductAttributionJson::components($this->queries->partiesOfComponents(new FindPartiesOfComponents(
            Links::product($productId),
            ProductAttributionJson::optionalRole($query),
            $query->optionalMoment('validAt') ?? $this->links->now(),
        ))));
    }

    /** `GET /product-attribution/v1/parties/{partyId}/products`: the products the party stands behind, by role, then product. */
    #[IsGranted(ProductAttributionPermissions::VIEW)]
    public function productsOfParty(string $partyId, Request $request): JsonResponse
    {
        $query = JsonBody::ofQuery($request);

        return new JsonResponse(ProductAttributionJson::links($this->queries->productsOf(new FindProductsOfParty(
            Links::party($partyId),
            ProductAttributionJson::optionalRole($query),
            $query->optionalMoment('validAt') ?? $this->links->now(),
        ))));
    }
}
