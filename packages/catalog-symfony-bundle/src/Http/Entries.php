<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Http;

use ArchIM\Catalog\PublishedLanguage\CatalogEntryId;
use ArchIM\Catalog\ReadModel\CatalogEntryRecord;
use ArchIM\Catalog\ReadModel\CatalogQueriesGateway;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The entry a path names, and the moment a request is carried out at. */
final readonly class Entries
{
    public function __construct(
        private CatalogQueriesGateway $queries,
        private EcotoneClockInterface $clock,
    ) {}

    /** @param \Closure(): \Throwable $otherwise thrown when the path holds no UUID */
    public static function entryId(string $entryId, \Closure $otherwise): CatalogEntryId
    {
        if (!Uuid::isValid($entryId)) {
            throw $otherwise();
        }

        return CatalogEntryId::ofString($entryId);
    }

    /** The entry the path names, with its whole content: `404` when there is none. */
    public function existing(string $entryId): CatalogEntryRecord
    {
        $notFound = static fn(): NotFoundHttpException => new NotFoundHttpException(\sprintf('Entry %s does not exist', $entryId));

        return $this->queries->entry(self::entryId($entryId, $notFound)) ?? throw $notFound();
    }

    /** Now, in UTC, from the kernel's clock. */
    public function now(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone('UTC'));
    }
}
