<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle\Http;

use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;
use ArchIM\ProductAttribution\ReadModel\ProductAttributionQueriesGateway;
use ArchIM\ProductAttribution\ReadModel\ProductPartyLinkRecord;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The link, product or party a path names, and the moment a request is carried out at. */
final readonly class Links
{
    public function __construct(
        private ProductAttributionQueriesGateway $queries,
        private EcotoneClockInterface $clock,
    ) {}

    /**
     * The product a path names, as Product identifies its definitions: by the value of its identifier, a UUID read as
     * one (in lower case, whatever case it is written in), anything else as text.
     */
    public static function product(string $productId): ProductId
    {
        return Uuid::isValid($productId) ? ProductId::of(ProductId::UUID, $productId) : ProductId::text($productId);
    }

    /** The party a path names; a party is known by the UUID Party gave it, so anything else names none: `404`. */
    public static function party(string $partyId): PartyId
    {
        if (!Uuid::isValid($partyId)) {
            throw new NotFoundHttpException(\sprintf('Party %s is not known', $partyId));
        }

        return PartyId::ofString($partyId);
    }

    /** @param \Closure(): \Throwable $otherwise thrown when the path holds no UUID */
    public static function linkId(string $linkId, \Closure $otherwise): ProductPartyLinkId
    {
        if (!Uuid::isValid($linkId)) {
            throw $otherwise();
        }

        return ProductPartyLinkId::ofString($linkId);
    }

    /** The link the path names, as it was added, with its validity now: `404` when there is none. */
    public function existing(string $linkId): ProductPartyLinkRecord
    {
        $notFound = static fn(): NotFoundHttpException => new NotFoundHttpException(\sprintf('Link %s does not exist', $linkId));

        return $this->queries->link(self::linkId($linkId, $notFound)) ?? throw $notFound();
    }

    /** Now, in UTC, from the kernel's clock. */
    public function now(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone('UTC'));
    }
}
