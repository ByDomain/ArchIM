<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage\Command;

use ArchIM\Party\Address\Address;
use ArchIM\Party\PublishedLanguage\PartyId;
use Assert\Assertion;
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
