<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Http;

use ArchIM\Catalog\ReadModel\CatalogQueriesGateway;
use ArchIM\Catalog\ReadModel\FindOffer;
use ArchIM\Catalog\ReadModel\FindRelatedOffers;
use ArchIM\CatalogSymfonyBundle\Security\CatalogPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** What a channel offers. */
final readonly class OfferController
{
    public function __construct(
        private CatalogQueriesGateway $queries,
        private Entries $entries,
    ) {}

    /**
     * `GET /catalog/v1/offer?channel=web&locale=pl-PL`: published entries offered in the channel, with a text in the
     * locale, valid at `validAt` (now unless given) and not withdrawn from it, whose product has a version valid then,
     * with that version's number and name; by name.
     */
    #[IsGranted(CatalogPermissions::VIEW)]
    public function offer(Request $request): JsonResponse
    {
        $query = JsonBody::ofQuery($request);

        return new JsonResponse(CatalogJson::offer($this->queries->offer(new FindOffer(
            CatalogJson::channel($query->string('channel')),
            CatalogJson::locale($query->string('locale')),
            $query->optionalMoment('validAt') ?? $this->entries->now(),
        ))));
    }

    /**
     * `POST /catalog/v1/offer/search`: the offer narrowed by every criterion given: words of the text in the locale or of
     * the product's name, a category with the categories below it, features of the product's version valid then (a
     * named feature, with a value it allows or a number within its range) and metadata the entry has.
     */
    #[IsGranted(CatalogPermissions::VIEW)]
    public function search(Request $request): JsonResponse
    {
        return new JsonResponse(CatalogJson::offer($this->queries->search(CatalogJson::searchOf(JsonBody::of($request), $this->entries->now()))));
    }

    /**
     * `GET /catalog/v1/products/{productId}/related-offers?channel=web&locale=pl-PL`: what the channel offers of the
     * products related to the product at `validAt` (now unless given), with the type and the direction of each relation.
     */
    #[IsGranted(CatalogPermissions::VIEW)]
    public function related(string $productId, Request $request): JsonResponse
    {
        $query = JsonBody::ofQuery($request);

        return new JsonResponse(CatalogJson::relatedOffers($this->queries->relatedOffers(new FindRelatedOffers(
            CatalogJson::product($productId),
            CatalogJson::channel($query->string('channel')),
            CatalogJson::locale($query->string('locale')),
            $query->optionalMoment('validAt') ?? $this->entries->now(),
        ))));
    }
}
