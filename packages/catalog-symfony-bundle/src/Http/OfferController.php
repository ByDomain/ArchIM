<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Http;

use ArchIM\Catalog\ReadModel\CatalogQueriesGateway;
use ArchIM\Catalog\ReadModel\FindOffer;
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
}
