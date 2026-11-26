<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Product\Event\DefinitionWithdrawn;
use ByDomain\ArchIM\Product\Event\DraftDefined;
use ByDomain\ArchIM\Product\Event\DraftDiscarded;
use ByDomain\ArchIM\Product\Event\VersionPublished;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\DefineDraft;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\DiscardDraft;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\PublishVersion;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\WithdrawDefinition;
use ByDomain\ArchIM\Product\PublishedLanguage\Exception\DefinitionException;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use Ecotone\EventSourcing\Attribute\AggregateType;
use Ecotone\EventSourcing\Attribute\Stream;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventSourcingAggregate;
use Ecotone\Modelling\Attribute\EventSourcingHandler;
use Ecotone\Modelling\Attribute\Identifier;
use Ecotone\Modelling\Attribute\QueryHandler;
use Ecotone\Modelling\WithAggregateVersioning;

/**
 * The definition of a product or package type, with a stable identity and immutable published versions. It is the
 * consistency unit only for "one draft at a time" and "versions follow each other in time": a draft is defined and
 * redefined freely, publishing makes it the next version valid from a business date, and a published version is never
 * changed (a change is a new version). Event-sourced, so the history of drafts and publications is kept.
 *
 * Version `n` is valid from its `validFrom` until the `validFrom` of version `n + 1` or the withdrawal (exclusive).
 */
#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class ProductDefinition
{
    use WithAggregateVersioning;

    public const string STREAM = 'product_definition';
    public const string AGGREGATE_TYPE = 'product_definition';

    /** The aggregate identifier: the string of `$id` (the event store's `_aggregate_id`). */
    #[Identifier]
    private string $productId;

    private ProductIdentifier $id;

    private ProductKind $kind;

    private ?Product $draft = null;

    private int $latestVersion = 0;

    private ?\DateTimeImmutable $latestValidFrom = null;

    private bool $withdrawn = false;

    /** @return list<object> */
    #[CommandHandler(ProductDefinitionGateway::DEFINE_DRAFT)]
    public static function defineFirstDraft(#[Payload] DefineDraft $command): array
    {
        return [new DraftDefined($command->definition->id(), $command->definition, $command->definedAt)];
    }

    /** @return list<object> */
    #[CommandHandler(ProductDefinitionGateway::DEFINE_DRAFT)]
    public function defineDraft(#[Payload] DefineDraft $command): array
    {
        $this->assertNotWithdrawn();
        if (ProductKind::of($command->definition) !== $this->kind) {
            throw DefinitionException::kindChanged($this->id, $this->kind);
        }

        return [new DraftDefined($this->id, $command->definition, $command->definedAt)];
    }

    /** @return list<object> */
    #[CommandHandler(ProductDefinitionGateway::DISCARD_DRAFT)]
    public function discardDraft(#[Payload] DiscardDraft $command): array
    {
        if ($this->draft === null) {
            throw DefinitionException::noDraft($this->id);
        }

        return [new DraftDiscarded($this->id, $command->discardedAt)];
    }

    /** @return list<object> */
    #[CommandHandler(ProductDefinitionGateway::PUBLISH_VERSION)]
    public function publishVersion(#[Payload] PublishVersion $command): array
    {
        $this->assertNotWithdrawn();
        if ($this->draft === null) {
            throw DefinitionException::noDraft($this->id);
        }
        $this->assertAfterLatestVersion($command->validFrom);

        return [new VersionPublished($this->id, $this->latestVersion + 1, $this->draft, $command->validFrom, $command->publishedAt)];
    }

    /** @return list<object> */
    #[CommandHandler(ProductDefinitionGateway::WITHDRAW)]
    public function withdraw(#[Payload] WithdrawDefinition $command): array
    {
        $this->assertNotWithdrawn();
        if ($this->latestVersion === 0) {
            throw DefinitionException::notPublished($this->id);
        }
        $this->assertAfterLatestVersion($command->withdrawnFrom);

        return [new DefinitionWithdrawn($this->id, $this->kind, $command->withdrawnFrom, $command->withdrawnAt)];
    }

    public function productId(): string
    {
        return $this->productId;
    }

    #[QueryHandler(ProductDefinitionGateway::DRAFT_OF)]
    public function draft(): ?Product
    {
        return $this->draft;
    }

    #[EventSourcingHandler]
    public function applyDraftDefined(DraftDefined $event): void
    {
        $this->productId = (string) $event->productId;
        $this->id = $event->productId;
        $this->kind = ProductKind::of($event->definition);
        $this->draft = $event->definition;
    }

    #[EventSourcingHandler]
    public function applyDraftDiscarded(DraftDiscarded $event): void
    {
        $this->draft = null;
    }

    #[EventSourcingHandler]
    public function applyVersionPublished(VersionPublished $event): void
    {
        $this->draft = null;
        $this->latestVersion = $event->versionNumber;
        $this->latestValidFrom = $event->validFrom;
    }

    #[EventSourcingHandler]
    public function applyDefinitionWithdrawn(DefinitionWithdrawn $event): void
    {
        $this->draft = null;
        $this->withdrawn = true;
    }

    private function assertNotWithdrawn(): void
    {
        if ($this->withdrawn) {
            throw DefinitionException::withdrawn($this->id);
        }
    }

    private function assertAfterLatestVersion(\DateTimeImmutable $date): void
    {
        if ($this->latestValidFrom !== null && $date <= $this->latestValidFrom) {
            throw DefinitionException::notAfterLatestVersion($this->id, $date, $this->latestValidFrom);
        }
    }
}
