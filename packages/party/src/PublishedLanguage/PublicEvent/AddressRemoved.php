<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/** An address of the party was removed. `id` is the party id (the party's addresses aggregate). */
final readonly class AddressRemoved implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.party.address_removed';

    /**
     * @param string $type EMAIL, GEO or GLN
     */
    public function __construct(
        public string $id,
        public int $version,
        public string $partyId,
        public string $addressId,
        public string $type,
        public \DateTimeImmutable $removedAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
