<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/**
 * The person's personal data was erased on request (right to erasure). Every consumer erases what it keeps of the
 * person: names, registered identifiers, addresses, and anything copied from earlier public events of the party.
 * `id` is the party id; the party itself, its roles and relationships stay.
 */
final readonly class PersonalDataErased implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.party.personal_data_erased';

    public function __construct(
        public string $id,
        public int $version,
        public \DateTimeImmutable $erasedAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
