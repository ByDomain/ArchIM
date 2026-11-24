<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/** A person was registered with its personal data, roles and registered identifiers. `id` is the party id. */
final readonly class PersonRegistered implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.party.person_registered';

    /**
     * @param list<string> $roles role names
     * @param list<array{type: string, value: string, validFrom: ?\DateTimeImmutable, validTo: ?\DateTimeImmutable}> $registeredIdentifiers
     */
    public function __construct(
        public string $id,
        public int $version,
        public string $firstName,
        public string $lastName,
        public array $roles,
        public array $registeredIdentifiers,
        public \DateTimeImmutable $registeredAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
