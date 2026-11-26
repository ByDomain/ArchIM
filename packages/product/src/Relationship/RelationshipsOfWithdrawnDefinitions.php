<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Relationship;

use ByDomain\ArchIM\Product\Event\DefinitionWithdrawn;
use ByDomain\ArchIM\Product\Infrastructure\Config\ProductConfig;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\InvalidateProductRelationship;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipGateway;
use Ecotone\Messaging\Attribute\Asynchronous;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\CommandBus;

/**
 * A withdrawn definition takes its relationships with it: each relationship still valid when the definition is
 * withdrawn ends just before `withdrawnFrom` (relationships include their end, versions do not).
 *
 * Asynchronous, in two steps on `product.housekeeping`, so that each relationship is ended in a transaction of its
 * own: the withdrawal enqueues `DefinitionWithdrawn` in its transaction; its handler enqueues one
 * `InvalidateProductRelationship` per relationship; each is handled on its own. A product may have many relationships,
 * and a short window of stale relationships is acceptable because they are information, not transactional rules.
 * Repeating any step is harmless: an invalidation only shortens a validity.
 *
 * A relationship that starts on or after `withdrawnFrom` cannot be shortened and stays as it is.
 */
final class RelationshipsOfWithdrawnDefinitions
{
    public const string END_RELATIONSHIP = 'product.housekeeping.end-relationship';

    #[Asynchronous(ProductConfig::HOUSEKEEPING)]
    #[EventHandler(listenTo: DefinitionWithdrawn::NAME, endpointId: 'product.housekeeping.relationships_of_withdrawn_definition')]
    public function whenDefinitionWithdrawn(DefinitionWithdrawn $event, #[Reference] ProductGraph $graph, #[Reference] CommandBus $commandBus): void
    {
        $validTo = $event->withdrawnFrom->modify('-1 microsecond');
        foreach ($graph->stillValidAt($event->productId, $event->withdrawnFrom) as $relationshipId) {
            $commandBus->sendWithRouting(self::END_RELATIONSHIP, new InvalidateProductRelationship($relationshipId, $validTo, $event->withdrawnAt));
        }
    }

    #[Asynchronous(ProductConfig::HOUSEKEEPING)]
    #[CommandHandler(self::END_RELATIONSHIP, endpointId: 'product.housekeeping.end_relationship')]
    public function endRelationship(InvalidateProductRelationship $command, #[Reference] CommandBus $commandBus): void
    {
        $commandBus->sendWithRouting(ProductRelationshipGateway::INVALIDATE, $command);
    }
}
