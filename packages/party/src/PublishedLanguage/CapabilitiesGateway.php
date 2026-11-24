<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage;

use ByDomain\ArchIM\Party\Capability\Capability;
use ByDomain\ArchIM\Party\Capability\CapabilityType;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddCapability;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\InvalidateCapability;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Header;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Modelling\Attribute\Identifier;

/**
 * A gateway call does not go through the command bus, so `withTransactionOnCommandBus` does not cover it:
 * `#[DbalTransaction]` makes the change and its outbox rows one transaction.
 */
#[DbalTransaction]
interface CapabilitiesGateway
{
    final public const string ADD_CAPABILITY = 'party.add-capability';
    final public const string INVALIDATE_CAPABILITY = 'party.invalidate-capability';
    final public const string FIND_CAPABILITIES = 'party.capability.find-capabilities';
    final public const string FIND_CAPABILITIES_VALID_AT = 'party.capability.find-capabilities-valid-at';
    final public const string FIND_CAPABILITIES_FILTER_BY_TYPE = 'party.capability.filter-by-type';

    #[BusinessMethod(self::ADD_CAPABILITY)]
    public function addCapability(#[Payload] AddCapability $command): void;

    #[BusinessMethod(self::INVALIDATE_CAPABILITY)]
    public function invalidateCapability(#[Payload] InvalidateCapability $command): void;

    /**
     * @return Capability[]
     */
    #[BusinessMethod(self::FIND_CAPABILITIES)]
    public function capabilitiesOf(
        #[Identifier]
        PartyId $partyId,
        #[Header(self::FIND_CAPABILITIES_FILTER_BY_TYPE)]
        ?CapabilityType $type = null,
    ): array;

    /**
     * @return Capability[]
     */
    #[BusinessMethod(self::FIND_CAPABILITIES_VALID_AT)]
    public function capabilitiesValidAt(
        #[Identifier]
        PartyId $partyId,
        #[Payload]
        \DateTimeImmutable $validAt,
        #[Header(self::FIND_CAPABILITIES_FILTER_BY_TYPE)]
        ?CapabilityType $type = null,
    ): array;
}
