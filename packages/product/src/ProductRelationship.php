<?php

declare(strict_types=1);

namespace ArchIM\Product;

use ArchIM\Product\Event\ProductRelationshipAdded;
use ArchIM\Product\Event\ProductRelationshipInvalidated;
use ArchIM\Product\PublishedLanguage\Command\AddProductRelationship;
use ArchIM\Product\PublishedLanguage\Command\InvalidateProductRelationship;
use ArchIM\Product\PublishedLanguage\Exception\ProductRelationshipNotAllowed;
use ArchIM\Product\PublishedLanguage\ProductRelationshipGateway;
use ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ArchIM\Product\Relationship\Policy\ProductRelationshipDefiningPolicy;
use ArchIM\Product\Relationship\ProductGraph;
use ArchIM\Product\Relationship\ProductRelationshipType;
use ArchIM\Product\Relationship\ProposedRelationship;
use ArchIM\Validity;
use Ecotone\EventSourcing\Attribute\AggregateType;
use Ecotone\EventSourcing\Attribute\Stream;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventSourcingAggregate;
use Ecotone\Modelling\Attribute\EventSourcingHandler;
use Ecotone\Modelling\Attribute\Identifier;
use Ecotone\Modelling\WithAggregateVersioning;

/**
 * A relationship between two product definitions, an entity of its own: a product does not hold its relationships, so
 * a change never loads its neighbourhood. It references definitions, not versions, and has its own validity. Created
 * only when the configured `ProductRelationshipDefiningPolicy` allows it, against the `ProductGraph`.
 */
#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class ProductRelationship
{
    use WithAggregateVersioning;

    public const string STREAM = 'product_relationship';
    public const string AGGREGATE_TYPE = 'product_relationship';

    #[Identifier]
    private ProductRelationshipId $relationshipId;

    private ProductIdentifier $from;

    private ProductIdentifier $to;

    private ProductRelationshipType $type;

    private Validity $validity;

    /** @return list<object> */
    #[CommandHandler(ProductRelationshipGateway::ADD)]
    public static function add(
        #[Payload]
        AddProductRelationship $command,
        #[Reference]
        ProductRelationshipDefiningPolicy $policy,
        #[Reference]
        ProductGraph $graph,
    ): array {
        $proposed = new ProposedRelationship($command->from, $command->to, $command->type, $command->quantity, $command->validity);
        $violation = $policy->violationOf($proposed, $graph);
        if ($violation !== null) {
            throw new ProductRelationshipNotAllowed($violation);
        }

        return [new ProductRelationshipAdded($command->relationshipId, $command->from, $command->to, $command->type, $command->quantity, $command->validity, $command->addedAt)];
    }

    /** @return list<object> */
    #[CommandHandler(ProductRelationshipGateway::INVALIDATE)]
    public function invalidate(#[Payload] InvalidateProductRelationship $command): array
    {
        if ($command->validTo < $this->validity->validFrom || $command->validTo >= $this->validity->validTo) {
            return [];
        }

        return [new ProductRelationshipInvalidated($this->relationshipId, $this->from, $this->to, $this->type, $command->validTo, $command->invalidatedAt)];
    }

    public function validity(): Validity
    {
        return $this->validity;
    }

    #[EventSourcingHandler]
    public function applyProductRelationshipAdded(ProductRelationshipAdded $event): void
    {
        $this->relationshipId = $event->relationshipId;
        $this->from = $event->from;
        $this->to = $event->to;
        $this->type = $event->type;
        $this->validity = $event->validity;
    }

    #[EventSourcingHandler]
    public function applyProductRelationshipInvalidated(ProductRelationshipInvalidated $event): void
    {
        $this->validity = Validity::between($this->validity->validFrom, $event->validTo);
    }
}
