<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure\ReadModel;

use ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\PartyRelationshipDefiningPolicy;
use ArchIM\Party\PartyRelationship\RelationshipName;
use ArchIM\Party\Roles\PartyRole;
use Interop\Queue\ConnectionFactory;

/**
 * Party's default relationship policy: both ends are registered parties, each holding the role it has in the
 * relationship, as the parties' read model has them within the command's transaction.
 */
final readonly class RegisteredPartiesInTheirRolesPolicy implements PartyRelationshipDefiningPolicy
{
    public function __construct(private ConnectionFactory $connectionFactory) {}

    public function canDefineFor(PartyRole $from, PartyRole $to, RelationshipName $name): bool
    {
        return $this->holds($from) && $this->holds($to);
    }

    private function holds(PartyRole $end): bool
    {
        return ReadModelConnection::of($this->connectionFactory)->fetchOne(
            'SELECT 1 FROM ' . PartiesProjection::PARTIES . ' WHERE party_id = :partyId AND jsonb_exists(roles, :role)',
            ['partyId' => (string) $end->partyId, 'role' => (string) $end->role],
        ) !== false;
    }
}
