<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Command;

use ByDomain\ArchIM\Party\Address\AddressDetails;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class RemoveAddress
{
    public function __construct(
        #[TargetIdentifier]
        public PartyId $partyId,
        public AddressDetails $details,
        public \DateTimeImmutable $removedAt,
    ) {}
}
