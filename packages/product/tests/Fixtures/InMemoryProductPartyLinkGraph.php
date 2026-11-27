<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Fixtures;

use ByDomain\ArchIM\Product\Event\DefinitionWithdrawn;
use ByDomain\ArchIM\Product\Event\ProductPartyLinkAdded;
use ByDomain\ArchIM\Product\Event\ProductPartyLinkInvalidated;
use ByDomain\ArchIM\Product\Event\VersionPublished;
use ByDomain\ArchIM\Product\PartyLink\ProductPartyLinkGraph;
use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Validity;
use Ecotone\Modelling\Attribute\EventHandler;

/**
 * `ProductPartyLinkGraph` in memory for the model tests: it follows Product's private events as the read models do, and
 * knows the parties a test says Party has registered (`know()`), as Product's record of Party's public events would.
 */
final class InMemoryProductPartyLinkGraph implements ProductPartyLinkGraph
{
    /** @var array<string, array{from: \DateTimeImmutable, until: ?\DateTimeImmutable}> published period by product id */
    private array $published = [];

    /** @var array<string, true> */
    private array $knownParties = [];

    /** @var array<string, array{product: string, role: string, party: string, validity: Validity}> */
    private array $links = [];

    public function know(PartyId ...$parties): void
    {
        foreach ($parties as $party) {
            $this->knownParties[(string) $party] = true;
        }
    }

    #[EventHandler(endpointId: 'fixture.party_link_graph.version_published')]
    public function whenVersionPublished(VersionPublished $event): void
    {
        $this->published[(string) $event->productId] ??= ['from' => $event->validFrom, 'until' => null];
    }

    #[EventHandler(endpointId: 'fixture.party_link_graph.definition_withdrawn')]
    public function whenDefinitionWithdrawn(DefinitionWithdrawn $event): void
    {
        $this->published[(string) $event->productId]['until'] = $event->withdrawnFrom;
    }

    #[EventHandler(endpointId: 'fixture.party_link_graph.link_added')]
    public function whenLinkAdded(ProductPartyLinkAdded $event): void
    {
        $this->links[(string) $event->linkId] = ['product' => (string) $event->product, 'role' => $event->role->name, 'party' => (string) $event->party, 'validity' => $event->validity];
    }

    #[EventHandler(endpointId: 'fixture.party_link_graph.link_invalidated')]
    public function whenLinkInvalidated(ProductPartyLinkInvalidated $event): void
    {
        $link = &$this->links[(string) $event->linkId];
        $link['validity'] = Validity::between($link['validity']->validFrom, $event->validTo);
    }

    public function isProductPublishedDuring(ProductIdentifier $product, Validity $validity): bool
    {
        $period = $this->published[(string) $product] ?? null;

        return $period !== null && $period['from'] <= $validity->validTo && ($period['until'] === null || $period['until'] > $validity->validFrom);
    }

    public function isPartyKnown(PartyId $party): bool
    {
        return isset($this->knownParties[(string) $party]);
    }

    public function overlapping(ProductIdentifier $product, ProductPartyRole $role, PartyId $party, Validity $validity): int
    {
        return \count(array_filter($this->links, static fn(array $link): bool => $link['product'] === (string) $product && $link['role'] === $role->name
            && $link['party'] === (string) $party && self::overlap($link['validity'], $validity)));
    }

    public function inRole(ProductIdentifier $product, ProductPartyRole $role, Validity $validity): int
    {
        return \count(array_filter($this->links, static fn(array $link): bool => $link['product'] === (string) $product && $link['role'] === $role->name
            && self::overlap($link['validity'], $validity)));
    }

    private static function overlap(Validity $a, Validity $b): bool
    {
        return $a->validFrom <= $b->validTo && $b->validFrom <= $a->validTo;
    }
}
