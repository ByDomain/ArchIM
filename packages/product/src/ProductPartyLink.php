<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Product\Event\ProductPartyLinkAdded;
use ByDomain\ArchIM\Product\Event\ProductPartyLinkInvalidated;
use ByDomain\ArchIM\Product\PartyLink\Policy\ProductPartyLinkDefiningPolicy;
use ByDomain\ArchIM\Product\PartyLink\ProductPartyLinkGraph;
use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\PartyLink\ProposedProductPartyLink;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\AddProductPartyLink;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\InvalidateProductPartyLink;
use ByDomain\ArchIM\Product\PublishedLanguage\Exception\ProductPartyLinkNotAllowed;
use ByDomain\ArchIM\Product\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductPartyLinkGateway;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductPartyLinkId;
use ByDomain\ArchIM\Validity;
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
 * A fact about a product: the party behind it in a role (manufacturer, brand owner, importer), for a validity. An
 * entity of its own, like a relationship between products: it references the definition, not a version, and holds only
 * the party's id; names and addresses stay in Party (ADR 0005). Created only when the configured
 * `ProductPartyLinkDefiningPolicy` allows it, against the `ProductPartyLinkGraph`.
 */
#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class ProductPartyLink
{
    use WithAggregateVersioning;

    public const string STREAM = 'product_party_link';
    public const string AGGREGATE_TYPE = 'product_party_link';

    #[Identifier]
    private ProductPartyLinkId $linkId;

    private ProductIdentifier $product;

    private ProductPartyRole $role;

    private PartyId $party;

    private Validity $validity;

    /** @return list<object> */
    #[CommandHandler(ProductPartyLinkGateway::ADD)]
    public static function add(
        #[Payload]
        AddProductPartyLink $command,
        #[Reference]
        ProductPartyLinkDefiningPolicy $policy,
        #[Reference]
        ProductPartyLinkGraph $graph,
    ): array {
        $violation = $policy->violationOf(new ProposedProductPartyLink($command->product, $command->role, $command->party, $command->validity), $graph);
        if ($violation !== null) {
            throw new ProductPartyLinkNotAllowed($violation);
        }

        return [new ProductPartyLinkAdded($command->linkId, $command->product, $command->role, $command->party, $command->validity, $command->addedAt)];
    }

    /** @return list<object> */
    #[CommandHandler(ProductPartyLinkGateway::INVALIDATE)]
    public function invalidate(#[Payload] InvalidateProductPartyLink $command): array
    {
        if ($command->validTo < $this->validity->validFrom || $command->validTo >= $this->validity->validTo) {
            return [];
        }

        return [new ProductPartyLinkInvalidated($this->linkId, $this->product, $this->role, $this->party, $command->validTo, $command->invalidatedAt)];
    }

    public function validity(): Validity
    {
        return $this->validity;
    }

    #[EventSourcingHandler]
    public function applyProductPartyLinkAdded(ProductPartyLinkAdded $event): void
    {
        $this->linkId = $event->linkId;
        $this->product = $event->product;
        $this->role = $event->role;
        $this->party = $event->party;
        $this->validity = $event->validity;
    }

    #[EventSourcingHandler]
    public function applyProductPartyLinkInvalidated(ProductPartyLinkInvalidated $event): void
    {
        $this->validity = Validity::between($this->validity->validFrom, $event->validTo);
    }
}
