<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/** An address of the party changed; the payload is the address as it is now. `id` is the party id (the party's addresses aggregate). */
final readonly class AddressUpdated implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.party.address_updated';

    /**
     * @param string $type EMAIL, GEO or GLN
     * @param list<string> $useTypes
     * @param array<string, string> $details EMAIL: {email}; GEO: {name, street, building, flat, city, zip, country}; GLN: {gln}
     */
    public function __construct(
        public string $id,
        public int $version,
        public string $partyId,
        public string $addressId,
        public string $type,
        public array $useTypes,
        public array $details,
        public ?\DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
        public \DateTimeImmutable $updatedAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
