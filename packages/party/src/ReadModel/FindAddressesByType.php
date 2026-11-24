<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\ReadModel;

use ByDomain\ArchIM\Party\Address\AddressType;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class FindAddressesByType
{
    public function __construct(
        #[TargetIdentifier]
        public PartyId $partyId,
        public AddressType $addressType,
    ) {}
}
