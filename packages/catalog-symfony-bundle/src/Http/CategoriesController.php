<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Http;

use ArchIM\Catalog\Category\Category;
use ArchIM\Catalog\PublishedLanguage\CategoryTreeGateway;
use ArchIM\Catalog\PublishedLanguage\Command\ReviseCategoryTree;
use ArchIM\Catalog\PublishedLanguage\Exception\CategoryTreeChangedMeanwhile;
use ArchIM\Catalog\ReadModel\CatalogQueriesGateway;
use ArchIM\Catalog\ReadModel\FindCategories;
use ArchIM\CatalogSymfonyBundle\Security\CatalogPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\Conflict;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use Ecotone\Messaging\Support\ConcurrencyException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The category tree of a channel, replaced whole by every revision. A revision names the version it is based on, so
 * that one made from a tree read before another revision is refused rather than undoing it.
 */
final readonly class CategoriesController
{
    public function __construct(
        private CategoryTreeGateway $gateway,
        private CatalogQueriesGateway $queries,
        private Entries $entries,
    ) {}

    /** `GET /catalog/v1/category-trees/{channel}`: the channel's tree with its version, every category in it, by id. */
    #[IsGranted(CatalogPermissions::VIEW)]
    public function tree(string $channel): JsonResponse
    {
        $name = CatalogJson::channel($channel);
        $tree = $this->queries->categoryTree($name) ?? throw new NotFoundHttpException(\sprintf('Channel %s has no category tree', $name));

        return new JsonResponse(CatalogJson::categoryTree($name, $tree));
    }

    /**
     * `PUT /catalog/v1/category-trees/{channel}`: the channel's tree replaced by `categories`, based on the version
     * `basedOn` (null for a channel with no tree yet); based on another version, a conflict. The tree it already is
     * changes nothing, whatever `basedOn` says, so that a repeated request whose answer was lost is answered alike.
     * It changes what the channel shows at once, so it is a publisher's.
     */
    #[IsGranted(CatalogPermissions::PUBLISH)]
    public function put(string $channel, Request $request): JsonResponse
    {
        $name = CatalogJson::channel($channel);
        $body = JsonBody::of($request);
        $basedOn = $body->intOrNull('basedOn');
        $categories = CatalogJson::categoriesOf($body);

        $current = $this->queries->categoryTree($name);
        if ($current === null || $current->categories != self::byId($categories)) {
            try {
                $this->gateway->revise(new ReviseCategoryTree($name, $categories, $basedOn, $this->entries->now()));
            } catch (CategoryTreeChangedMeanwhile|ConcurrencyException $changed) {
                throw new Conflict(\sprintf('The category tree of %s was revised meanwhile: read it again', $name), $changed);
            }
        }
        $tree = CatalogJson::categoryTree($name, $this->queries->categoryTree($name) ?? throw new \LogicException(\sprintf('The category tree of %s was revised but cannot be read', $name)));

        return new JsonResponse($tree, $current === null ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    /**
     * `GET /catalog/v1/categories?channel=web&locale=pl-PL`: the categories the channel shows at `validAt` (now unless
     * given), each with its name in the locale (null when it has none there), a parent before its children.
     */
    #[IsGranted(CatalogPermissions::VIEW)]
    public function shown(Request $request): JsonResponse
    {
        $query = JsonBody::ofQuery($request);

        return new JsonResponse(CatalogJson::categories($this->queries->categories(new FindCategories(
            CatalogJson::channel($query->string('channel')),
            CatalogJson::locale($query->string('locale')),
            $query->optionalMoment('validAt') ?? $this->entries->now(),
        ))));
    }

    /**
     * @param list<Category> $categories
     *
     * @return list<Category> by id, the order the tree is recorded and read in
     */
    private static function byId(array $categories): array
    {
        usort($categories, static fn(Category $a, Category $b): int => strcmp((string) $a->id, (string) $b->id));

        return $categories;
    }
}
