<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy;

use ByDomain\ArchIM\Party\PartyRelationship\RelationshipName;
use ByDomain\ArchIM\Party\Roles\PartyRole;

final class AlwaysAllowPartyRelationshipDefiningPolicy implements PartyRelationshipDefiningPolicy
{
    public function canDefineFor(PartyRole $from, PartyRole $to, RelationshipName $name): bool
    {
        return true;
    }
}
