<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage\Command;

use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class RemoveAddress
{
    public function __construct(
        #[TargetIdentifier]
        public PartyId $partyId,
        public AddressId $addressId,
        public \DateTimeImmutable $removedAt,
    ) {}
}
