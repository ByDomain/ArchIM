<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Http;

use ArchIM\Product\PublishedLanguage\Command\PublishVersion;
use ArchIM\Product\PublishedLanguage\Command\WithdrawDefinition;
use ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use ArchIM\Product\ReadModel\ProductQueriesGateway;
use ArchIM\ProductSymfonyBundle\Security\ProductPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Publishing a definition's draft as its next version, and withdrawing the definition. A published version never
 * changes and a withdrawal is final: the draft published is gone, so a repeated publication is refused, and a withdrawn
 * definition takes nothing more but the same withdrawal again (a `PUT`), which changes nothing.
 */
final readonly class PublicationController
{
    public function __construct(
        private ProductDefinitionGateway $gateway,
        private ProductQueriesGateway $queries,
        private Definitions $definitions,
        private UrlGeneratorInterface $urls,
    ) {}

    /**
     * `POST /product/v1/definitions/{productId}/versions`: the draft becomes version `n + 1`, valid from `validFrom`
     * (after the start of the latest version) until the next version or the withdrawal.
     */
    #[IsGranted(ProductPermissions::PUBLISH)]
    public function publish(string $productId, Request $request): JsonResponse
    {
        $id = $this->definitions->existing($productId);
        $validFrom = JsonBody::of($request)->moment('validFrom');
        ConcurrentChange::retried(fn() => $this->gateway->publishVersion(new PublishVersion($id, $validFrom, $this->definitions->now())));
        $versions = $this->queries->versions($id);
        $version = $versions[array_key_last($versions)];

        return new JsonResponse(ProductJson::version($version), Response::HTTP_CREATED, [
            'Location' => $this->urls->generate(ProductRoutes::VERSION, ['productId' => (string) $id, 'versionNumber' => $version->versionNumber]),
        ]);
    }

    /** `PUT /product/v1/definitions/{productId}/withdrawal`: no version is valid from `withdrawnFrom` on. */
    #[IsGranted(ProductPermissions::PUBLISH)]
    public function withdraw(string $productId, Request $request): Response
    {
        $id = $this->definitions->existing($productId);
        $withdrawnFrom = JsonBody::of($request)->moment('withdrawnFrom');
        ConcurrentChange::retried(fn() => $this->gateway->withdraw(new WithdrawDefinition($id, $withdrawnFrom, $this->definitions->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
