<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Assert\Assertion;

/**
 * The command Ordering sends to the orderer's `ReplyTo` when the order reaches a final state (fulfilled, or cancelled
 * with or without issues; a failed order is cancelled with an ERROR issue). `context` is the orderer's own
 * correlation from `ReplyTo`, returned unchanged.
 */
final readonly class OrderFinished implements \JsonSerializable
{
    /**
     * @param Issue[] $issues checked to be a list
     * @param array<string, string> $context
     */
    public function __construct(
        public OrderId $orderId,
        public string $processId,
        public OrderStatus $status,
        public array $issues,
        public array $context,
    ) {
        Assertion::true(array_is_list($issues), 'Order issues must be a list');
        Assertion::allIsInstanceOf($issues, Issue::class);
    }

    public function isFulfilled(): bool
    {
        return $this->state()->isFulfilled();
    }

    public function isFailed(): bool
    {
        return $this->state()->isFailed();
    }

    /** The JSON an orderer in another deployment receives (`ReplyTo::$service`). */
    public function jsonSerialize(): array
    {
        return [
            'orderId' => (string) $this->orderId,
            'processId' => $this->processId,
            'status' => $this->status->value,
            'failed' => $this->isFailed(),
            'issues' => Issue::listToArray($this->issues),
            'context' => $this->context,
        ];
    }

    /** @param array{orderId: string, processId: string, status: string, issues: list<array<string, mixed>>, context: array<string, string>} $reply */
    public static function fromArray(array $reply): self
    {
        return new self(OrderId::ofString($reply['orderId']), $reply['processId'], OrderStatus::from($reply['status']), Issue::listFromArray($reply['issues']), $reply['context']);
    }

    private function state(): OrderState
    {
        return new OrderState($this->status, $this->issues);
    }
}
