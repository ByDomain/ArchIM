<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage;

use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddPartyRelationship;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\InvalidatePartyRelationship;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * A gateway call does not go through the command bus, so `withTransactionOnCommandBus` does not cover it:
 * `#[DbalTransaction]` makes the change and its outbox rows one transaction.
 */
#[DbalTransaction]
interface PartyRelationshipGateway
{
    final public const string ADD_PARTY_RELATIONSHIP = 'party.add-party-relationship';
    final public const string INVALIDATE_PARTY_RELATIONSHIP = 'party.invalidate-party-relationship';

    #[BusinessMethod(self::ADD_PARTY_RELATIONSHIP)]
    public function addPartyRelationship(#[Payload] AddPartyRelationship $command): void;

    #[BusinessMethod(self::INVALIDATE_PARTY_RELATIONSHIP)]
    public function invalidatePartyRelationship(#[Payload] InvalidatePartyRelationship $command): void;
}
