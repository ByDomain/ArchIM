<?php

declare(strict_types=1);

namespace ArchIM\Product\Fixtures;

use ArchIM\Product\Event\DefinitionWithdrawn;
use ArchIM\Product\Event\ProductRelationshipAdded;
use ArchIM\Product\Event\ProductRelationshipInvalidated;
use ArchIM\Product\Event\VersionPublished;
use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ArchIM\Product\Relationship\ProductGraph;
use ArchIM\Product\Relationship\ProductRelationshipType;
use ArchIM\Validity;
use Ecotone\Modelling\Attribute\EventHandler;

/**
 * `ProductGraph` in memory for the model tests: it follows Product's private events as the read models do (published
 * and withdrawn definitions, relationships with their validity).
 */
final class InMemoryProductGraph implements ProductGraph
{
    /** @var array<string, array{from: \DateTimeImmutable, until: ?\DateTimeImmutable}> published period by product id */
    private array $published = [];

    /** @var array<string, array{id: ProductRelationshipId, from: string, to: string, type: ProductRelationshipType, validity: Validity}> */
    private array $edges = [];

    #[EventHandler(endpointId: 'fixture.graph.version_published')]
    public function whenVersionPublished(VersionPublished $event): void
    {
        $this->published[(string) $event->productId] ??= ['from' => $event->validFrom, 'until' => null];
    }

    #[EventHandler(endpointId: 'fixture.graph.definition_withdrawn')]
    public function whenDefinitionWithdrawn(DefinitionWithdrawn $event): void
    {
        $this->published[(string) $event->productId]['until'] = $event->withdrawnFrom;
    }

    #[EventHandler(endpointId: 'fixture.graph.relationship_added')]
    public function whenRelationshipAdded(ProductRelationshipAdded $event): void
    {
        $this->edges[(string) $event->relationshipId] = ['id' => $event->relationshipId, 'from' => (string) $event->from, 'to' => (string) $event->to, 'type' => $event->type, 'validity' => $event->validity];
    }

    #[EventHandler(endpointId: 'fixture.graph.relationship_invalidated')]
    public function whenRelationshipInvalidated(ProductRelationshipInvalidated $event): void
    {
        $edge = &$this->edges[(string) $event->relationshipId];
        $edge['validity'] = Validity::between($edge['validity']->validFrom, $event->validTo);
    }

    public function isPublishedDuring(ProductIdentifier $product, Validity $validity): bool
    {
        $period = $this->published[(string) $product] ?? null;

        return $period !== null && $period['from'] <= $validity->validTo && ($period['until'] === null || $period['until'] > $validity->validFrom);
    }

    public function leadsTo(ProductIdentifier $from, ProductIdentifier $to, ProductRelationshipType $type, Validity $validity): bool
    {
        $reached = [(string) $from => true];
        $queue = [(string) $from];
        while ($queue !== []) {
            $current = array_shift($queue);
            foreach ($this->edges as $edge) {
                if ($edge['from'] === $current && $edge['type'] === $type && self::overlap($edge['validity'], $validity) && !isset($reached[$edge['to']])) {
                    $reached[$edge['to']] = true;
                    $queue[] = $edge['to'];
                }
            }
        }

        return isset($reached[(string) $to]);
    }

    public function overlapping(ProductIdentifier $from, ProductIdentifier $to, ProductRelationshipType $type, Validity $validity): int
    {
        return \count(array_filter($this->edges, static fn(array $edge): bool => $edge['type'] === $type
            && self::overlap($edge['validity'], $validity)
            && (($edge['from'] === (string) $from && $edge['to'] === (string) $to) || ($type->isSymmetric() && $edge['from'] === (string) $to && $edge['to'] === (string) $from))));
    }

    public function outgoing(ProductIdentifier $product, ProductRelationshipType $type, Validity $validity): int
    {
        return \count(array_filter($this->edges, static fn(array $edge): bool => $edge['type'] === $type
            && self::overlap($edge['validity'], $validity)
            && ($edge['from'] === (string) $product || ($type->isSymmetric() && $edge['to'] === (string) $product))));
    }

    public function stillValidAt(ProductIdentifier $product, \DateTimeImmutable $at): array
    {
        return array_values(array_map(
            static fn(array $edge): ProductRelationshipId => $edge['id'],
            array_filter($this->edges, static fn(array $edge): bool => ($edge['from'] === (string) $product || $edge['to'] === (string) $product)
                && $edge['validity']->validTo >= $at && $edge['validity']->validFrom < $at),
        ));
    }

    private static function overlap(Validity $a, Validity $b): bool
    {
        return $a->validFrom <= $b->validTo && $b->validFrom <= $a->validTo;
    }
}
