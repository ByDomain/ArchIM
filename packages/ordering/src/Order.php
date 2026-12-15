<?php

declare(strict_types=1);

namespace ArchIM\Ordering;

use ArchIM\Messaging\Reply\ReplyTo;
use ArchIM\Ordering\Event\FulfillmentStateUpdated;
use ArchIM\Ordering\Event\OrderCancelled;
use ArchIM\Ordering\Event\OrderConfirmed;
use ArchIM\Ordering\Event\OrderLineAdded;
use ArchIM\Ordering\Event\OrderLineRemoved;
use ArchIM\Ordering\Event\OrderPlaced;
use ArchIM\Ordering\Event\OrderReachedFinalState;
use ArchIM\Ordering\Fulfillment\OrderServicesLocator;
use ArchIM\Ordering\PublishedLanguage\AddLine;
use ArchIM\Ordering\PublishedLanguage\CreateOrder;
use ArchIM\Ordering\PublishedLanguage\Exception\CannotAddLinesException;
use ArchIM\Ordering\PublishedLanguage\Exception\CannotCancelOrderException;
use ArchIM\Ordering\PublishedLanguage\Exception\CannotModifyLinesException;
use ArchIM\Ordering\PublishedLanguage\Exception\OnlyDraftOrdersCanBeConfirmedException;
use ArchIM\Ordering\PublishedLanguage\Exception\OrderLineNotFoundException;
use ArchIM\Ordering\PublishedLanguage\FulfillmentStatus;
use ArchIM\Ordering\PublishedLanguage\Issue;
use ArchIM\Ordering\PublishedLanguage\LinePartiesOf;
use ArchIM\Ordering\PublishedLanguage\OrderGateway;
use ArchIM\Ordering\PublishedLanguage\OrderId;
use ArchIM\Ordering\PublishedLanguage\OrderLine;
use ArchIM\Ordering\PublishedLanguage\OrderParties;
use ArchIM\Ordering\PublishedLanguage\OrderState;
use ArchIM\Ordering\PublishedLanguage\OrderStatus;
use ArchIM\Ordering\PublishedLanguage\RemoveLine;
use ArchIM\Ordering\PublishedLanguage\UpdateFulfillmentState;
use ArchIM\Ordering\RoleValidation\RoleValidationPolicyLocator;
use Assert\Assertion;
use Ecotone\EventSourcing\Attribute\AggregateType;
use Ecotone\EventSourcing\Attribute\Stream;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventSourcingAggregate;
use Ecotone\Modelling\Attribute\EventSourcingHandler;
use Ecotone\Modelling\Attribute\Identifier;
use Ecotone\Modelling\Attribute\QueryHandler;
use Ecotone\Modelling\WithAggregateVersioning;

/**
 * A request for fulfillment of products by a process (`processId`). Ordering coordinates the fulfillment but does not
 * perform it: on confirmation the process's fulfiller starts (a local `OrderServices`, or a fulfiller in another
 * deployment reacting to `public.ordering.order_confirmed`) and reports its progress back.
 *
 * Event-sourced: the stream keeps the original intent (`OrderPlaced`) and every later change with its reason, so it is
 * always clear what was ordered, what changed, when and why. Orders carry no business date: Ordering orchestrates for
 * business models, which date their own facts.
 */
#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class Order
{
    use WithAggregateVersioning;

    public const string STREAM = 'ordering_order';
    public const string AGGREGATE_TYPE = 'order';

    #[Identifier]
    private OrderId $orderId;

    private string $processId;

    private OrderParties $parties;

    /** @var list<OrderLine> */
    private array $lines = [];

    private ?ReplyTo $replyTo = null;

    private OrderStatus $status = OrderStatus::DRAFT;

    /** @var list<Issue> */
    private array $issues = [];

    public function __construct() {}

    /** @return list<object> */
    #[CommandHandler(OrderGateway::CREATE)]
    public static function create(#[Payload] CreateOrder $command, #[Reference] RoleValidationPolicyLocator $roles): array
    {
        $parties = OrderParties::of($command->parties, $roles->forOrderLevel($command->processId));
        $lines = [];
        foreach ($command->orderLines as $line) {
            $lines[] = self::validLine($line, $lines, $command->processId, $roles);
        }

        return [new OrderPlaced($command->orderId, $command->processId, $parties, $lines, $command->replyTo)];
    }

    /** @return list<object> */
    #[CommandHandler(OrderGateway::ADD_LINE)]
    public function addLine(#[Payload] AddLine $command, #[Reference] RoleValidationPolicyLocator $roles): array
    {
        if (!$this->status->canAddLines()) {
            throw CannotAddLinesException::inStatus($this->status);
        }

        return [new OrderLineAdded($this->orderId, self::validLine($command->line, $this->lines, $this->processId, $roles), $command->reason)];
    }

    /** @return list<object> */
    #[CommandHandler(OrderGateway::REMOVE_LINE)]
    public function removeLine(#[Payload] RemoveLine $command): array
    {
        if (!$this->status->canModifyLines()) {
            throw CannotModifyLinesException::inStatus($this->status);
        }
        if (!array_any($this->lines, static fn(OrderLine $line): bool => $line->id->equals($command->lineId))) {
            throw OrderLineNotFoundException::for($command->lineId);
        }

        $afterConfirmation = $this->status !== OrderStatus::DRAFT;
        Assertion::true(
            !$afterConfirmation || trim((string) $command->reason) !== '',
            'A line of a confirmed order is removed only with a reason',
        );

        return [new OrderLineRemoved($this->orderId, $this->processId, $command->lineId, $command->reason, $afterConfirmation)];
    }

    /** @return list<object> */
    #[CommandHandler(OrderGateway::CONFIRM)]
    public function confirm(#[Reference] OrderServicesLocator $fulfillers): array
    {
        if ($this->status !== OrderStatus::DRAFT) {
            throw new OnlyDraftOrdersCanBeConfirmedException();
        }

        $fulfillers->forProcess($this->processId)->startFulfillment($this->orderId);

        return [new OrderConfirmed($this->orderId, $this->processId, $this->parties, $this->lines)];
    }

    /** @return list<object> */
    #[CommandHandler(OrderGateway::CANCEL)]
    public function cancel(#[Reference] OrderServicesLocator $fulfillers): array
    {
        if (!$this->status->canCancel()) {
            throw CannotCancelOrderException::inStatus($this->status);
        }

        $fulfillmentStarted = $this->status !== OrderStatus::DRAFT;
        if ($fulfillmentStarted) {
            $fulfillers->forProcess($this->processId)->cancelFulfillment($this->orderId);
        }

        $events = [new OrderCancelled($this->orderId, $this->processId, $fulfillmentStarted)];
        // The orderer already got its one reply when the order was fulfilled.
        if ($this->status !== OrderStatus::FULFILLED && $this->replyTo !== null) {
            $events[] = new OrderReachedFinalState($this->orderId, $this->processId, OrderStatus::CANCELLED, [], $this->replyTo);
        }

        return $events;
    }

    /**
     * Progress reported by the fulfiller. A repeated report of the final state the order is already in is ignored, so
     * a fulfiller in another deployment may deliver it again.
     *
     * @return list<object>
     */
    #[CommandHandler(OrderGateway::UPDATE_FULFILLMENT_STATE)]
    public function updateFulfillmentState(#[Payload] UpdateFulfillmentState $command): array
    {
        $status = match ($command->status) {
            FulfillmentStatus::NOT_STARTED => $this->status,
            FulfillmentStatus::IN_PROGRESS, FulfillmentStatus::PARTIALLY_COMPLETED => OrderStatus::PROCESSING,
            FulfillmentStatus::COMPLETED => OrderStatus::FULFILLED,
            FulfillmentStatus::FAILED => OrderStatus::CANCELLED,
        };

        if ($this->status->isFinal() && $status === $this->status) {
            return [];
        }

        Assertion::true(
            $this->status === OrderStatus::CONFIRMED || $this->status === OrderStatus::PROCESSING,
            'Cannot update fulfillment in status: ' . $this->status->name,
        );

        $events = [new FulfillmentStateUpdated($this->orderId, $command->status, $status, $command->issues)];
        if ($status->isFinal() && $this->replyTo !== null) {
            $events[] = new OrderReachedFinalState($this->orderId, $this->processId, $status, $command->issues, $this->replyTo);
        }

        return $events;
    }

    #[EventSourcingHandler]
    public function applyOrderPlaced(OrderPlaced $event): void
    {
        $this->orderId = $event->orderId;
        $this->processId = $event->processId;
        $this->parties = $event->parties;
        $this->lines = $event->lines;
        $this->replyTo = $event->replyTo;
    }

    #[EventSourcingHandler]
    public function applyOrderLineAdded(OrderLineAdded $event): void
    {
        $this->lines[] = $event->line;
    }

    #[EventSourcingHandler]
    public function applyOrderLineRemoved(OrderLineRemoved $event): void
    {
        $this->lines = array_values(array_filter($this->lines, static fn(OrderLine $line): bool => !$line->id->equals($event->lineId)));
    }

    #[EventSourcingHandler]
    public function applyOrderConfirmed(OrderConfirmed $event): void
    {
        $this->status = OrderStatus::CONFIRMED;
    }

    #[EventSourcingHandler]
    public function applyOrderCancelled(OrderCancelled $event): void
    {
        $this->status = OrderStatus::CANCELLED;
        $this->issues = [];
    }

    #[EventSourcingHandler]
    public function applyFulfillmentStateUpdated(FulfillmentStateUpdated $event): void
    {
        $this->status = $event->status;
        $this->issues = $event->issues;
    }

    #[QueryHandler(OrderGateway::STATE)]
    public function state(): OrderState
    {
        return new OrderState($this->status, $this->issues);
    }

    /** @return list<OrderLine> */
    #[QueryHandler(OrderGateway::LINES)]
    public function lines(): array
    {
        return $this->lines;
    }

    #[QueryHandler(OrderGateway::PARTIES)]
    public function parties(): OrderParties
    {
        return $this->parties;
    }

    #[QueryHandler(OrderGateway::LINE_PARTIES)]
    public function linePartiesOf(#[Payload] LinePartiesOf $query): OrderParties
    {
        $line = array_find($this->lines, static fn(OrderLine $line): bool => $line->id->equals($query->lineId));
        if ($line === null) {
            throw OrderLineNotFoundException::for($query->lineId);
        }

        return $line->hasLineLevelParties() ? OrderParties::merge($this->parties, OrderParties::validated(...$line->parties)) : $this->parties;
    }

    /**
     * A line under an id no other line of the order has, its parties in the roles the process allows on a line.
     *
     * @param list<OrderLine> $others
     */
    private static function validLine(OrderLine $line, array $others, string $processId, RoleValidationPolicyLocator $roles): OrderLine
    {
        Assertion::false(
            array_any($others, static fn(OrderLine $other): bool => $other->id->equals($line->id)),
            \sprintf('Order line %s is in the order already', $line->id),
        );
        OrderParties::of($line->parties, $roles->forOrderLineLevel($processId));

        return $line;
    }
}
