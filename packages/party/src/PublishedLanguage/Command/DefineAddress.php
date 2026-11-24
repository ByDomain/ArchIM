<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Party\Address\Address;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class DefineAddress
{
    public function __construct(
        #[TargetIdentifier]
        public PartyId $partyId,
        public Address $address,
        public \DateTimeImmutable $definedAt,
    ) {
        Assertion::true(
            $partyId->equals($address->partyId()),
            'DefineAddress.partyId must match address.partyId()',
        );
    }
}
