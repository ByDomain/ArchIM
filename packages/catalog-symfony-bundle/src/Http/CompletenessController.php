<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Http;

use ArchIM\Catalog\ReadModel\CatalogQueriesGateway;
use ArchIM\Catalog\ReadModel\FindCompleteness;
use ArchIM\Catalog\ReadModel\FindIncompleteEntries;
use ArchIM\CatalogSymfonyBundle\Security\CatalogPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * What an entry lacks for a channel against the deployment's requirements of completeness: the channel itself, a text
 * in a locale, a metadata key, a category it shows, a category gone from it, a party of a role.
 */
final readonly class CompletenessController
{
    public function __construct(
        private CatalogQueriesGateway $queries,
        private Entries $entries,
    ) {}

    /** `GET /catalog/v1/entries/{entryId}/completeness?channel=web`: the entry's gaps in the channel at `validAt`. */
    #[IsGranted(CatalogPermissions::VIEW)]
    public function entry(string $entryId, Request $request): JsonResponse
    {
        $notFound = static fn(): NotFoundHttpException => new NotFoundHttpException(\sprintf('Entry %s does not exist', $entryId));
        $query = JsonBody::ofQuery($request);
        $channel = CatalogJson::channel($query->string('channel'));
        $completeness = $this->queries->completeness(new FindCompleteness(
            Entries::entryId($entryId, $notFound),
            $channel,
            $query->optionalMoment('validAt') ?? $this->entries->now(),
        )) ?? throw $notFound();

        return new JsonResponse(CatalogJson::completeness($completeness, $channel));
    }

    /**
     * `GET /catalog/v1/incomplete-entries?channel=web`: the published entries offered in the channel at `validAt` (now
     * unless given) that lack something there, with their gaps; by id.
     */
    #[IsGranted(CatalogPermissions::VIEW)]
    public function incomplete(Request $request): JsonResponse
    {
        $query = JsonBody::ofQuery($request);
        $channel = CatalogJson::channel($query->string('channel'));

        return new JsonResponse(CatalogJson::incompleteEntries($this->queries->incompleteEntries(new FindIncompleteEntries(
            $channel,
            $query->optionalMoment('validAt') ?? $this->entries->now(),
        )), $channel));
    }
}
