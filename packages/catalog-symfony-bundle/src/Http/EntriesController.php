<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Http;

use ArchIM\Catalog\PublishedLanguage\CatalogEntryGateway;
use ArchIM\Catalog\PublishedLanguage\Command\CreateCatalogEntry;
use ArchIM\Catalog\PublishedLanguage\Command\ReviseCatalogEntry;
use ArchIM\Catalog\ReadModel\CatalogEntryRecord;
use ArchIM\Catalog\ReadModel\CatalogQueriesGateway;
use ArchIM\Catalog\ReadModel\FindEntriesOfProduct;
use ArchIM\Catalog\ReadModel\FindProductParties;
use ArchIM\CatalogSymfonyBundle\Security\CatalogPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\Conflict;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Catalog entries under ids clients choose. An entry is drafted by the first `PUT` of its id and its content replaced
 * by every later one; it offers one product for good, so another product under its id is a conflict.
 */
final readonly class EntriesController
{
    public function __construct(
        private CatalogEntryGateway $gateway,
        private CatalogQueriesGateway $queries,
        private Entries $entries,
        private UrlGeneratorInterface $urls,
    ) {}

    /** `GET /catalog/v1/entries/{entryId}`: the entry with its whole content, whatever its state. */
    #[IsGranted(CatalogPermissions::VIEW)]
    public function entry(string $entryId): JsonResponse
    {
        return new JsonResponse(CatalogJson::entry($this->entries->existing($entryId)));
    }

    /**
     * `PUT /catalog/v1/entries/{entryId}`: a draft entry offering `product` with the content sent, or the content of the
     * entry replaced by it, draft or published. The same content again changes nothing.
     */
    #[IsGranted(CatalogPermissions::EDIT)]
    public function put(string $entryId, Request $request): JsonResponse
    {
        $id = Entries::entryId($entryId, static fn(): MalformedRequest => new MalformedRequest(\sprintf('An entry id is a UUID, not %s', $entryId)));
        $body = JsonBody::of($request);
        $product = CatalogJson::product($body->string('product'));
        $content = CatalogJson::contentOf($body);
        $now = $this->entries->now();

        // decided anew at every attempt: an entry another request drafted meanwhile makes this one a revision
        $existing = ConcurrentChange::retried(function () use ($id, $product, $content, $now): ?CatalogEntryRecord {
            $existing = $this->queries->entry($id);
            if ($existing === null) {
                $this->gateway->create(new CreateCatalogEntry($id, $product, $content, $now));

                return null;
            }
            if (!$existing->product->equals($product)) {
                throw new Conflict(\sprintf('Entry %s offers product %s; another product is another entry', $id, $existing->product));
            }
            if ($existing->content != $content) {
                $this->gateway->revise(new ReviseCatalogEntry($id, $content, $now));
            }

            return $existing;
        });
        $entry = CatalogJson::entry($this->entries->existing((string) $id));

        return $existing === null
            ? new JsonResponse($entry, Response::HTTP_CREATED, ['Location' => $this->urls->generate(CatalogRoutes::ENTRY, ['entryId' => (string) $id])])
            : new JsonResponse($entry);
    }

    /** `GET /catalog/v1/products/{productId}/entries`: every entry of the product, whatever its state, by id. */
    #[IsGranted(CatalogPermissions::VIEW)]
    public function ofProduct(string $productId): JsonResponse
    {
        return new JsonResponse(CatalogJson::entries($this->queries->entriesOf(new FindEntriesOfProduct(CatalogJson::product($productId)))));
    }

    /**
     * `GET /catalog/v1/products/{productId}/parties`: the parties linked to the product at `validAt` (now unless given),
     * by role, each with its name then as Catalog knows it (null when it does not).
     */
    #[IsGranted(CatalogPermissions::VIEW)]
    public function parties(string $productId, Request $request): JsonResponse
    {
        return new JsonResponse(CatalogJson::parties($this->queries->productParties(new FindProductParties(
            CatalogJson::product($productId),
            JsonBody::ofQuery($request)->optionalMoment('validAt') ?? $this->entries->now(),
        ))));
    }
}
