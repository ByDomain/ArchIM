<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Infrastructure\ReadModel;

use ByDomain\ArchIM\Crm\Interaction\KnownInteractions;
use ByDomain\ArchIM\Crm\PublishedLanguage\InteractionId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use Doctrine\DBAL\Connection;
use Interop\Queue\ConnectionFactory;

/** The interactions CRM knows, from the timelines, kept in the transaction of the command that recorded them. */
final readonly class TimelineInteractions implements KnownInteractions
{
    public function __construct(private ConnectionFactory $connectionFactory) {}

    public function isAbout(InteractionId $interaction, PartyId $party): bool
    {
        return (bool) $this->connection()->fetchOne(
            'SELECT 1 FROM ' . TimelineProjection::TABLE . ' WHERE interaction_id = :interaction AND about = :party AND NOT retracted',
            ['interaction' => (string) $interaction, 'party' => (string) $party],
        );
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
