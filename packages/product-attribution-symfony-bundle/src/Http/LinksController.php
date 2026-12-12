<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle\Http;

use ArchIM\ProductAttribution\PublishedLanguage\Command\AddProductPartyLink;
use ArchIM\ProductAttribution\PublishedLanguage\Command\InvalidateProductPartyLink;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkGateway;
use ArchIM\ProductAttribution\ReadModel\ProductAttributionQueriesGateway;
use ArchIM\ProductAttribution\ReadModel\ProductPartyLinkRecord;
use ArchIM\ProductAttributionSymfonyBundle\Security\ProductAttributionPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\Conflict;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use ArchIM\Validity;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Links between products and the parties behind them, under ids clients choose. A link is added once: the same link
 * again is answered as it is, other data under its id is a conflict. It is ended at a business date, and never
 * lengthened.
 */
final readonly class LinksController
{
    public function __construct(
        private ProductPartyLinkGateway $gateway,
        private ProductAttributionQueriesGateway $queries,
        private Links $links,
        private UrlGeneratorInterface $urls,
    ) {}

    /** `GET /product-attribution/v1/links/{linkId}`: the link as it was added, with its validity now. */
    #[IsGranted(ProductAttributionPermissions::VIEW)]
    public function link(string $linkId): JsonResponse
    {
        return new JsonResponse(ProductAttributionJson::link($this->links->existing($linkId)));
    }

    /**
     * `PUT /product-attribution/v1/links/{linkId}`: `party` is the `role` of `product`, valid from `validFrom` to
     * `validTo` (both inclusive, open when not given), as Product attribution's policies allow it.
     */
    #[IsGranted(ProductAttributionPermissions::LINK)]
    public function add(string $linkId, Request $request): JsonResponse
    {
        $id = Links::linkId($linkId, static fn(): MalformedRequest => new MalformedRequest(\sprintf('A link id is a UUID, not %s', $linkId)));
        $body = JsonBody::of($request);
        $product = ProductAttributionJson::product($body->object('product'));
        $role = ProductAttributionJson::role($body->string('role'));
        $party = ProductAttributionJson::party($body->string('party'), 'party');
        $validFrom = $body->optionalMoment('validFrom');
        $validTo = $body->optionalMoment('validTo');
        $now = $this->links->now();

        // decided anew at every attempt: a link another request added meanwhile makes this one a repetition
        $existing = ConcurrentChange::retried(function () use ($id, $product, $role, $party, $validFrom, $validTo, $now): ?ProductPartyLinkRecord {
            $existing = $this->queries->link($id);
            if ($existing === null) {
                $this->gateway->add(new AddProductPartyLink($id, $product, $role, $party, $now, Validity::between($validFrom, $validTo)));
            }

            return $existing;
        });
        if ($existing === null) {
            return new JsonResponse(ProductAttributionJson::link($this->links->existing((string) $id)), Response::HTTP_CREATED, [
                'Location' => $this->urls->generate(ProductAttributionRoutes::LINK, ['linkId' => (string) $id]),
            ]);
        }
        // a product is identified by the value of its identifier, whatever its type, as Product identifies it
        $same = $existing->product->equals($product)
            && $existing->role->equals($role)
            && $existing->party->equals($party)
            && $existing->validFrom == $validFrom
            && $existing->validTo == $validTo;
        if (!$same) {
            throw new Conflict(\sprintf('Link %s is already added with other data', $id));
        }

        return new JsonResponse(ProductAttributionJson::link($existing));
    }

    /**
     * `PUT /product-attribution/v1/links/{linkId}/end`: the link holds no more after `validTo` (inclusive). An end only
     * shortens it: one before its start or not before its current end changes nothing.
     */
    #[IsGranted(ProductAttributionPermissions::LINK)]
    public function end(string $linkId, Request $request): Response
    {
        $id = $this->links->existing($linkId)->linkId;
        $validTo = JsonBody::of($request)->moment('validTo');
        ConcurrentChange::retried(fn() => $this->gateway->invalidate(new InvalidateProductPartyLink($id, $validTo, $this->links->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
