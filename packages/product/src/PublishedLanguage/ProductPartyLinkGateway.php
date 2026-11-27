<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage;

use ByDomain\ArchIM\Product\PublishedLanguage\Command\AddProductPartyLink;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\InvalidateProductPartyLink;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * Links between products and the parties behind them. Read them from `ProductQueriesGateway` (parties of a product,
 * products of a party, parties of an assembly's components). A gateway call does not go through the command bus, so
 * `#[DbalTransaction]` makes the change and its outbox rows one transaction.
 */
#[DbalTransaction]
interface ProductPartyLinkGateway
{
    final public const string ADD = 'product.party_link.add';
    final public const string INVALIDATE = 'product.party_link.invalidate';

    #[BusinessMethod(self::ADD)]
    public function add(#[Payload] AddProductPartyLink $command): void;

    #[BusinessMethod(self::INVALIDATE)]
    public function invalidate(#[Payload] InvalidateProductPartyLink $command): void;
}
