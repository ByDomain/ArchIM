<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage\Command;

use ArchIM\Party\Address\AddressDetails;
use ArchIM\Party\PublishedLanguage\PartyId;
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
