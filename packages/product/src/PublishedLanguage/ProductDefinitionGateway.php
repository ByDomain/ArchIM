<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage;

use ByDomain\ArchIM\Product\Product;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\DefineDraft;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\DiscardDraft;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\PublishVersion;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\WithdrawDefinition;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Modelling\Attribute\Identifier;

/**
 * The lifecycle of a product or package type definition: draft → publish a version → … → withdraw. Published versions
 * are read from `ProductQueriesGateway`. A gateway call does not go through the command bus, so `#[DbalTransaction]`
 * makes the change and its outbox rows one transaction.
 */
#[DbalTransaction]
interface ProductDefinitionGateway
{
    final public const string DEFINE_DRAFT = 'product.definition.define-draft';
    final public const string DISCARD_DRAFT = 'product.definition.discard-draft';
    final public const string PUBLISH_VERSION = 'product.definition.publish-version';
    final public const string WITHDRAW = 'product.definition.withdraw';
    final public const string DRAFT_OF = 'product.definition.draft-of';

    #[BusinessMethod(self::DEFINE_DRAFT)]
    public function defineDraft(#[Payload] DefineDraft $command): void;

    #[BusinessMethod(self::DISCARD_DRAFT)]
    public function discardDraft(#[Payload] DiscardDraft $command): void;

    #[BusinessMethod(self::PUBLISH_VERSION)]
    public function publishVersion(#[Payload] PublishVersion $command): void;

    #[BusinessMethod(self::WITHDRAW)]
    public function withdraw(#[Payload] WithdrawDefinition $command): void;

    /** The current draft, or null when the definition has none. */
    #[BusinessMethod(self::DRAFT_OF)]
    public function draftOf(#[Identifier] ProductIdentifier $productId): ?Product;
}
