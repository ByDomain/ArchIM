<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\Roles\PartyRole;
use ByDomain\ArchIM\Party\Roles\Role;
use Ecotone\Messaging\Attribute\Converter;

final class PartyRoleConverter
{
    #[Converter]
    public function convertTo(array $value): PartyRole
    {
        return new PartyRole(
            PartyId::ofString($value['partyId']),
            Role::of($value['role']),
        );
    }

    #[Converter]
    public function convertFrom(PartyRole $partyRole): array
    {
        return [
            'partyId' => (string) $partyRole->partyId,
            'role' => (string) $partyRole->role,
        ];
    }
}
