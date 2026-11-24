<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Assert\Assertion;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class UpdateFulfillmentState
{
    /** @param Issue[] $issues checked to be a list */
    public function __construct(
        #[TargetIdentifier]
        public OrderId $orderId,
        public FulfillmentStatus $status,
        public array $issues = [],
    ) {
        Assertion::true(array_is_list($issues), 'Fulfillment issues must be a list');
        Assertion::allIsInstanceOf($issues, Issue::class);
        Assertion::true($status !== FulfillmentStatus::FAILED || $issues !== [], 'A failed fulfillment must carry at least one issue');
    }

    /**
     * The JSON a fulfiller in another deployment sends:
     * `{"orderId": "…", "status": "completed", "issues": [{"code", "severity", "foundAt", "context"}]}`.
     *
     * @param array{orderId: string, status: string, issues?: list<array{code: string, severity: string, foundAt: string, context?: array<string, mixed>}>} $command
     */
    public static function fromArray(array $command): self
    {
        return new self(OrderId::ofString($command['orderId']), FulfillmentStatus::from($command['status']), Issue::listFromArray($command['issues'] ?? []));
    }
}
