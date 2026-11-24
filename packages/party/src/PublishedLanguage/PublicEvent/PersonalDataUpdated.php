<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/** A person's personal data changed. `id` is the party id. */
final readonly class PersonalDataUpdated implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.party.personal_data_updated';

    public function __construct(
        public string $id,
        public int $version,
        public string $firstName,
        public string $lastName,
        public \DateTimeImmutable $updatedAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
