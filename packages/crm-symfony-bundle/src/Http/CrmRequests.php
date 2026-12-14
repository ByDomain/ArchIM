<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Http;

use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Crm\ReadModel\CrmQueriesGateway;
use ArchIM\Crm\ReadModel\InteractionRecord;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The interaction or party a path names, and the moment a request is carried out at. */
final readonly class CrmRequests
{
    public function __construct(
        private CrmQueriesGateway $queries,
        private EcotoneClockInterface $clock,
    ) {}

    /** @param \Closure(): \Throwable $otherwise thrown when the path holds no UUID */
    public static function interactionId(string $interactionId, \Closure $otherwise): InteractionId
    {
        if (!Uuid::isValid($interactionId)) {
            throw $otherwise();
        }

        return InteractionId::ofString($interactionId);
    }

    /** The party a path names; a party is known by the UUID Party gave it, so anything else names none: `404`. */
    public static function party(string $partyId): PartyId
    {
        if (!Uuid::isValid($partyId)) {
            throw new NotFoundHttpException(\sprintf('Party %s is not known', $partyId));
        }

        return PartyId::ofString($partyId);
    }

    /** The interaction the path names, retracted too: `404` when none was recorded under its id. */
    public function existing(string $interactionId): InteractionRecord
    {
        $notFound = static fn(): NotFoundHttpException => new NotFoundHttpException(\sprintf('Interaction %s does not exist', $interactionId));

        return $this->queries->interaction(self::interactionId($interactionId, $notFound)) ?? throw $notFound();
    }

    /** Now, in UTC, from the kernel's clock. */
    public function now(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone('UTC'));
    }
}
