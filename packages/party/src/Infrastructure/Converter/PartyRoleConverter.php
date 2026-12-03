<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure\Converter;

use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\Roles\PartyRole;
use ArchIM\Party\Roles\Role;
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
