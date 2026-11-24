<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierDefiningPolicy;

use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;

final class AlwaysAllowRegisteredIdentifierDefiningPolicy implements RegisteredIdentifierDefiningPolicy
{
    public function isIdentifierDefinitionAllowedFor(array $existingIdentifiers, RegisteredIdentifier $identifier): bool
    {
        return true;
    }
}
