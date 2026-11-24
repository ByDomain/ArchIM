<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage;

use ByDomain\ArchIM\Party\PublishedLanguage\Command\DefineAddress;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveAddress;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * A gateway call does not go through the command bus, so `withTransactionOnCommandBus` does not cover it:
 * `#[DbalTransaction]` makes the change and its outbox rows one transaction.
 */
#[DbalTransaction]
interface AddressesGateway
{
    final public const string DEFINE_ADDRESS = 'party.define-address';
    final public const string REMOVE_ADDRESS = 'party.remove-address';

    #[BusinessMethod(self::DEFINE_ADDRESS)]
    public function defineAddress(#[Payload] DefineAddress $command): void;

    #[BusinessMethod(self::REMOVE_ADDRESS)]
    public function removeAddress(#[Payload] RemoveAddress $command): void;
}
