<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Http;

use ArchIM\Product\PublishedLanguage\Command\DefineDraft;
use ArchIM\Product\PublishedLanguage\Command\DiscardDraft;
use ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use ArchIM\ProductSymfonyBundle\Security\ProductPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The draft of a definition: at most one, defined and redefined until it is published as the next version or
 * discarded. The first draft defines the definition under the identifier the client chose, and fixes its kind.
 */
final readonly class DraftsController
{
    public function __construct(
        private ProductDefinitionGateway $gateway,
        private Definitions $definitions,
        private UrlGeneratorInterface $urls,
    ) {}

    /** `GET /product/v1/definitions/{productId}/draft`. */
    #[IsGranted(ProductPermissions::VIEW)]
    public function draft(string $productId): JsonResponse
    {
        $id = Definitions::identifier($productId);
        $draft = $this->definitions->draftOf($id) ?? throw new NotFoundHttpException(\sprintf('Definition %s has no draft', $id));

        return new JsonResponse(DefinitionJson::of($draft));
    }

    /**
     * `PUT /product/v1/definitions/{productId}/draft`: the body is the whole definition; `201` when the definition had
     * no draft, `200` when it replaced one. Safe to repeat: the draft it already is is answered as it is, defined again
     * only when it differs.
     */
    #[IsGranted(ProductPermissions::DEFINE)]
    public function define(string $productId, Request $request): JsonResponse
    {
        $id = Definitions::identifier($productId);
        $definition = DefinitionJson::definition(JsonBody::of($request));
        if ((string) $definition->id() !== (string) $id) {
            throw new MalformedRequest(\sprintf('id.value must be %s, the definition of the path, not %s', $id, $definition->id()));
        }
        $now = $this->definitions->now();

        // decided anew at every attempt: a draft another request defined meanwhile makes this one a change of it
        $hadDraft = ConcurrentChange::retried(function () use ($id, $definition, $now): bool {
            try {
                $draft = $this->definitions->draftOf($id);
            } catch (NotFoundHttpException) {
                $draft = null;
            }
            if ($draft === null || DefinitionJson::of($draft) !== DefinitionJson::of($definition)) {
                $this->gateway->defineDraft(new DefineDraft($definition, $now));
            }

            return $draft !== null;
        });

        return !$hadDraft
            ? new JsonResponse(DefinitionJson::of($definition), Response::HTTP_CREATED, ['Location' => $this->urls->generate(ProductRoutes::DRAFT, ['productId' => (string) $id])])
            : new JsonResponse(DefinitionJson::of($definition));
    }

    /** `DELETE /product/v1/definitions/{productId}/draft`: safe to repeat, a definition without a draft keeps none. */
    #[IsGranted(ProductPermissions::DEFINE)]
    public function discard(string $productId): Response
    {
        $id = Definitions::identifier($productId);
        if ($this->definitions->draftOf($id) !== null) {
            ConcurrentChange::retried(fn() => $this->gateway->discardDraft(new DiscardDraft($id, $this->definitions->now())));
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
