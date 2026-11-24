<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/** The organization's name for a use was defined, changed or invalidated; the payload is the name as it is now, with its validity (a null bound is open). `id` is the party id. */
final readonly class OrganizationNameChanged implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.party.organization_name_changed';

    public function __construct(
        public string $id,
        public int $version,
        public string $use,
        public string $name,
        public ?\DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
        public \DateTimeImmutable $changedAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
