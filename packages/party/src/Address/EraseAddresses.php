<?php

declare(strict_types=1);

namespace ArchIM\Party\Address;

use ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** Remove every address of a person whose personal data is erased. Sent by Party itself, not part of its published language. */
final readonly class EraseAddresses
{
    public const string ROUTING_KEY = 'party.erase-addresses';

    public function __construct(
        #[TargetIdentifier]
        public PartyId $partyId,
        public \DateTimeImmutable $erasedAt,
    ) {}
}
