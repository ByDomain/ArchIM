<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\ReadModel;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;

/** A party as it is now: its names (with their validity), roles and registered identifiers. */
final readonly class PartyRecord
{
    /**
     * @param list<PartyName> $names
     * @param list<string> $roles
     * @param list<RegisteredIdentifierRecord> $registeredIdentifiers
     */
    public function __construct(
        public PartyId $partyId,
        public PartyKind $kind,
        public ?string $firstName,
        public ?string $lastName,
        public array $names,
        public array $roles,
        public array $registeredIdentifiers,
        public \DateTimeImmutable $registeredAt,
    ) {}
}
