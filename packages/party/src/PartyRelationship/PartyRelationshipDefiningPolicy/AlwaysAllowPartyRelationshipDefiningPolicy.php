<?php

declare(strict_types=1);

namespace ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy;

use ArchIM\Party\PartyRelationship\RelationshipName;
use ArchIM\Party\Roles\PartyRole;

final class AlwaysAllowPartyRelationshipDefiningPolicy implements PartyRelationshipDefiningPolicy
{
    public function canDefineFor(PartyRole $from, PartyRole $to, RelationshipName $name): bool
    {
        return true;
    }
}
