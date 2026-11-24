<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/** An organization was registered with its names, roles and registered identifiers. `id` is the party id. */
final readonly class OrganizationRegistered implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.party.organization_registered';

    /**
     * @param list<array{name: string, use: string, validFrom: ?\DateTimeImmutable, validTo: ?\DateTimeImmutable}> $names
     * @param list<string> $roles role names
     * @param list<array{type: string, value: string, validFrom: ?\DateTimeImmutable, validTo: ?\DateTimeImmutable}> $registeredIdentifiers
     */
    public function __construct(
        public string $id,
        public int $version,
        public array $names,
        public array $roles,
        public array $registeredIdentifiers,
        public \DateTimeImmutable $registeredAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
