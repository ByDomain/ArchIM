<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage;

use ByDomain\ArchIM\Product\PublishedLanguage\Command\AddProductRelationship;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\InvalidateProductRelationship;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * Relationships between products. Read them from `ProductQueriesGateway` (components, where-used, related products).
 * A gateway call does not go through the command bus, so `#[DbalTransaction]` makes the change and its outbox rows one
 * transaction.
 */
#[DbalTransaction]
interface ProductRelationshipGateway
{
    final public const string ADD = 'product.relationship.add';
    final public const string INVALIDATE = 'product.relationship.invalidate';

    #[BusinessMethod(self::ADD)]
    public function add(#[Payload] AddProductRelationship $command): void;

    #[BusinessMethod(self::INVALIDATE)]
    public function invalidate(#[Payload] InvalidateProductRelationship $command): void;
}
