<?php

declare(strict_types=1);

namespace ArchIM\Ordering;

use ArchIM\Messaging\PublicEvent;
use ArchIM\Ordering\Fixture\Orders;
use ArchIM\Ordering\Fixture\RecordingOrderServices;
use ArchIM\Ordering\Fulfillment\OrderServicesLocator;
use ArchIM\Ordering\Infrastructure\Distributed\FulfillmentStateReceiver;
use ArchIM\Ordering\PublishedLanguage\AddLine;
use ArchIM\Ordering\PublishedLanguage\CreateOrder;
use ArchIM\Ordering\PublishedLanguage\Exception\CannotAddLinesException;
use ArchIM\Ordering\PublishedLanguage\Exception\CannotCancelOrderException;
use ArchIM\Ordering\PublishedLanguage\Exception\OnlyDraftOrdersCanBeConfirmedException;
use ArchIM\Ordering\PublishedLanguage\Exception\OrderLineNotFoundException;
use ArchIM\Ordering\PublishedLanguage\FulfillmentStatus;
use ArchIM\Ordering\PublishedLanguage\Issue;
use ArchIM\Ordering\PublishedLanguage\LinePartiesOf;
use ArchIM\Ordering\PublishedLanguage\OrderGateway;
use ArchIM\Ordering\PublishedLanguage\OrderId;
use ArchIM\Ordering\PublishedLanguage\OrderLineId;
use ArchIM\Ordering\PublishedLanguage\OrderStatus;
use ArchIM\Ordering\PublishedLanguage\PartyInOrder;
use ArchIM\Ordering\PublishedLanguage\PartySnapshot;
use ArchIM\Ordering\PublishedLanguage\PublicEvent\OrderCancelled;
use ArchIM\Ordering\PublishedLanguage\PublicEvent\OrderConfirmed;
use ArchIM\Ordering\PublishedLanguage\RemoveLine;
use ArchIM\Ordering\PublishedLanguage\RoleInOrder;
use ArchIM\Ordering\PublishedLanguage\UpdateFulfillmentState;
use ArchIM\Ordering\RoleValidation\OrderLevelRolePolicy;
use ArchIM\Ordering\RoleValidation\OrderLineLevelRolePolicy;
use ArchIM\Ordering\RoleValidation\RoleValidationPolicyLocator;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OrderTest extends TestCase
{
    #[Test]
    public function a_new_order_is_a_draft_with_its_lines_and_parties(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = OrderId::random();
        $line = Orders::line();

        $this->orders($ecotone)->createOrder(Orders::create($orderId, lines: [$line]));

        self::assertSame(OrderStatus::DRAFT, $this->orders($ecotone)->stateOf($orderId)->status);
        self::assertEquals([$line], $this->orders($ecotone)->linesOf($orderId));
        self::assertSame(Orders::ORDERER_PARTY, $this->orders($ecotone)->partiesOf($orderId)->partyWithRole(RoleInOrder::of(RoleInOrder::ORDERER))->partyId());
    }

    #[Test]
    public function confirming_starts_the_local_fulfiller_of_the_process_and_publishes_the_order(): void
    {
        $fulfiller = new RecordingOrderServices();
        $ecotone = OrderingTestSupport::bootstrap(new OrderServicesLocator([Orders::PROCESS => $fulfiller]));
        $orderId = OrderId::random();
        $line = Orders::line();
        $this->orders($ecotone)->createOrder(Orders::create($orderId, lines: [$line]));

        $this->orders($ecotone)->confirm($orderId);

        self::assertSame(OrderStatus::CONFIRMED, $this->orders($ecotone)->stateOf($orderId)->status);
        self::assertSame(['start ' . $orderId], $fulfiller->calls);
        $published = $this->published($ecotone);
        self::assertCount(1, $published);
        self::assertInstanceOf(OrderConfirmed::class, $published[0]);
        self::assertSame((string) $orderId, $published[0]->id);
        self::assertSame(Orders::PROCESS, $published[0]->processId);
        self::assertSame([$line->toArray()], $published[0]->lines);
        self::assertSame(['ORDERER', 'PAYER'], $published[0]->parties[0]['roles']);
    }

    #[Test]
    public function a_process_fulfilled_in_another_deployment_learns_about_the_order_from_the_public_event_only(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = OrderId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId, processId: 'remote-process'));

        $this->orders($ecotone)->confirm($orderId);

        self::assertSame(['remote-process'], array_map(static fn(OrderConfirmed $event): string => $event->processId, $this->published($ecotone)));
    }

    #[Test]
    public function an_order_is_confirmed_once(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = $this->confirmedOrder($ecotone);

        $this->expectException(OnlyDraftOrdersCanBeConfirmedException::class);
        $this->expectExceptionMessage('Only DRAFT orders can be confirmed');

        $this->orders($ecotone)->confirm($orderId);
    }

    #[Test]
    public function a_failed_fulfillment_cancels_the_order_and_keeps_its_reason(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = $this->confirmedOrder($ecotone);
        $issue = Issue::error('PARTNER_UNAVAILABLE', new \DateTimeImmutable('2026-11-24 10:00:00'));

        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::FAILED, [$issue]));

        $state = $this->orders($ecotone)->stateOf($orderId);
        self::assertSame(OrderStatus::CANCELLED, $state->status);
        self::assertEquals([$issue], $state->issues);
        self::assertTrue($state->isFailed());
    }

    #[Test]
    public function a_completed_fulfillment_fulfills_the_order(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = $this->confirmedOrder($ecotone);

        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::IN_PROGRESS));
        self::assertSame(OrderStatus::PROCESSING, $this->orders($ecotone)->stateOf($orderId)->status);

        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::COMPLETED));
        self::assertTrue($this->orders($ecotone)->stateOf($orderId)->isFulfilled());
    }

    #[Test]
    public function a_not_started_fulfillment_leaves_the_status_untouched(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = $this->confirmedOrder($ecotone);

        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::NOT_STARTED));

        self::assertSame(OrderStatus::CONFIRMED, $this->orders($ecotone)->stateOf($orderId)->status);
    }

    #[Test]
    public function a_repeated_report_of_the_final_state_is_ignored(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = $this->confirmedOrder($ecotone);

        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::COMPLETED));
        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::COMPLETED));

        self::assertTrue($this->orders($ecotone)->stateOf($orderId)->isFulfilled());
    }

    #[Test]
    public function a_finished_order_rejects_a_different_fulfillment_report(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = $this->confirmedOrder($ecotone);
        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::COMPLETED));

        $this->expectExceptionMessage('Cannot update fulfillment in status: FULFILLED');

        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::IN_PROGRESS));
    }

    #[Test]
    public function a_fulfiller_in_another_deployment_reports_progress_as_json(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = $this->confirmedOrder($ecotone);

        $ecotone->sendCommandWithRoutingKey(FulfillmentStateReceiver::UPDATE_FULFILLMENT_STATE, [
            'orderId' => (string) $orderId,
            'status' => 'failed',
            'issues' => [['code' => 'PARTNER_UNAVAILABLE', 'severity' => 'error', 'foundAt' => '2026-11-24T10:00:00+00:00', 'context' => ['region' => 'PL-MA']]],
        ]);

        $state = $this->orders($ecotone)->stateOf($orderId);
        self::assertTrue($state->isFailed());
        self::assertSame(['region' => 'PL-MA'], $state->issues[0]->context);
    }

    #[Test]
    public function cancelling_a_draft_starts_no_fulfiller_and_records_no_reason(): void
    {
        $fulfiller = new RecordingOrderServices();
        $ecotone = OrderingTestSupport::bootstrap(new OrderServicesLocator([Orders::PROCESS => $fulfiller]));
        $orderId = OrderId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId));

        $this->orders($ecotone)->cancel($orderId);

        self::assertSame(OrderStatus::CANCELLED, $this->orders($ecotone)->stateOf($orderId)->status);
        self::assertSame([], $this->orders($ecotone)->stateOf($orderId)->issues);
        self::assertSame([], $fulfiller->calls);
        self::assertEquals([new OrderCancelled((string) $orderId, 2, Orders::PROCESS, false)], $this->published($ecotone));
    }

    #[Test]
    public function cancelling_a_confirmed_order_cancels_its_fulfillment(): void
    {
        $fulfiller = new RecordingOrderServices();
        $ecotone = OrderingTestSupport::bootstrap(new OrderServicesLocator([Orders::PROCESS => $fulfiller]));
        $orderId = $this->confirmedOrder($ecotone);

        $this->orders($ecotone)->cancel($orderId);

        self::assertSame(['start ' . $orderId, 'cancel ' . $orderId], $fulfiller->calls);
        $cancelled = array_values(array_filter($this->published($ecotone), static fn(PublicEvent $event): bool => $event instanceof OrderCancelled));
        self::assertTrue($cancelled[0]->fulfillmentStarted);
        self::assertSame(3, $cancelled[0]->version, "created 1, confirmed 2, cancelled 3");
    }

    #[Test]
    public function an_order_is_cancelled_once(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = OrderId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId));
        $this->orders($ecotone)->cancel($orderId);

        $this->expectException(CannotCancelOrderException::class);
        $this->expectExceptionMessage('Cannot cancel order in status: CANCELLED');

        $this->orders($ecotone)->cancel($orderId);
    }

    #[Test]
    public function lines_are_added_only_to_a_draft(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = $this->confirmedOrder($ecotone);

        $this->expectException(CannotAddLinesException::class);
        $this->expectExceptionMessage('Cannot add lines in status: CONFIRMED');

        $this->orders($ecotone)->addLine(new AddLine($orderId, Orders::line()));
    }

    #[Test]
    public function an_order_is_placed_with_lines_of_their_own_ids(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $lineId = OrderLineId::random();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(\sprintf('Order line %s is in the order already', $lineId));

        $this->orders($ecotone)->createOrder(Orders::create(OrderId::random(), lines: [Orders::line($lineId), Orders::line($lineId)]));
    }

    #[Test]
    public function a_line_is_added_under_an_id_no_line_of_the_order_has(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = OrderId::random();
        $lineId = OrderLineId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId, lines: [Orders::line($lineId)]));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(\sprintf('Order line %s is in the order already', $lineId));

        $this->orders($ecotone)->addLine(new AddLine($orderId, Orders::line($lineId)));
    }

    #[Test]
    public function a_line_is_removed_once(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = OrderId::random();
        $lineId = OrderLineId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId, lines: [Orders::line($lineId), Orders::line()]));
        $this->orders($ecotone)->removeLine(new RemoveLine($orderId, $lineId));

        self::assertCount(1, $this->orders($ecotone)->linesOf($orderId));
        $this->expectException(OrderLineNotFoundException::class);
        $this->expectExceptionMessage('Order line not found: ' . $lineId);

        $this->orders($ecotone)->removeLine(new RemoveLine($orderId, $lineId));
    }

    #[Test]
    public function a_line_of_a_confirmed_order_is_removed_only_with_a_reason_and_the_fulfiller_learns_it(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = OrderId::random();
        $lineId = OrderLineId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId, lines: [Orders::line($lineId), Orders::line()]));
        $this->orders($ecotone)->confirm($orderId);

        try {
            $this->orders($ecotone)->removeLine(new RemoveLine($orderId, $lineId));
            self::fail('A confirmed order lost a line without a reason.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('A line of a confirmed order is removed only with a reason', $exception->getMessage());
        }
        $this->orders($ecotone)->removeLine(new RemoveLine($orderId, $lineId, 'customer withdrew it'));

        self::assertCount(1, $this->orders($ecotone)->linesOf($orderId));
        $removed = array_values(array_filter($this->published($ecotone), static fn(PublicEvent $event): bool => $event instanceof \ArchIM\Ordering\PublishedLanguage\PublicEvent\OrderLineRemoved));
        self::assertEquals([new \ArchIM\Ordering\PublishedLanguage\PublicEvent\OrderLineRemoved((string) $orderId, 3, Orders::PROCESS, (string) $lineId, 'customer withdrew it')], $removed);
    }

    #[Test]
    public function changes_of_a_draft_are_not_published_but_kept_with_their_reason(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = OrderId::random();
        $lineId = OrderLineId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId));
        $this->orders($ecotone)->addLine(new AddLine($orderId, Orders::line($lineId), 'second visit'));
        $this->orders($ecotone)->removeLine(new RemoveLine($orderId, $lineId));

        $recorded = $ecotone->getRecordedEvents();
        self::assertSame(
            [\ArchIM\Ordering\Event\OrderPlaced::class, \ArchIM\Ordering\Event\OrderLineAdded::class, \ArchIM\Ordering\Event\OrderLineRemoved::class],
            array_map(get_class(...), $recorded),
            'the stream keeps the original intent and every change, and nothing of a draft is published',
        );
        self::assertSame('second visit', $recorded[1]->reason);
    }

    #[Test]
    public function the_parties_of_a_line_take_over_the_roles_the_line_defines(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = OrderId::random();
        $lineId = OrderLineId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId, lines: [Orders::line($lineId, [Orders::contactOnLine()])]));

        $parties = $this->orders($ecotone)->linePartiesOf(new LinePartiesOf($orderId, $lineId));

        self::assertSame(Orders::CONTACT_PARTY, $parties->partyWithRole(RoleInOrder::of(RoleInOrder::DELIVERY_CONTACT))->partyId());
        self::assertSame(Orders::ORDERER_PARTY, $parties->partyWithRole(RoleInOrder::of(RoleInOrder::ORDERER))->partyId());
    }

    #[Test]
    public function the_role_policy_of_the_process_applies_to_the_order_and_to_every_line(): void
    {
        $ecotone = OrderingTestSupport::bootstrap(roles: new RoleValidationPolicyLocator(
            [Orders::PROCESS => new OrderLevelRolePolicy()],
            [Orders::PROCESS => new OrderLineLevelRolePolicy()],
        ));
        $orderId = OrderId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId));

        $this->expectExceptionMessage('PAYER role is only allowed at order level');

        $this->orders($ecotone)->addLine(new AddLine($orderId, Orders::line(parties: [Orders::contactOnLine(), Orders::partyOnLine(RoleInOrder::PAYER)])));
    }

    #[Test]
    public function a_process_without_a_registered_policy_accepts_roles_of_its_own(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = OrderId::random();

        $this->orders($ecotone)->createOrder(Orders::create($orderId, lines: [Orders::line(parties: [Orders::partyOnLine('DEBTOR')])]));

        self::assertSame(OrderStatus::DRAFT, $this->orders($ecotone)->stateOf($orderId)->status);
    }

    /** @return iterable<string, array{\Closure(): CreateOrder, string}> */
    public static function refused_new_order_provider(): iterable
    {
        yield 'an order without an executor' => [
            static fn() => new CreateOrder(OrderId::random(), [Orders::line()], [PartyInOrder::of(PartySnapshot::of(Orders::ORDERER_PARTY, 'Acme'), RoleInOrder::of(RoleInOrder::ORDERER))], Orders::PROCESS),
            'EXECUTOR role must appear exactly once, found: 0',
        ];
        yield 'a payer on a line' => [
            static fn() => Orders::create(OrderId::random(), lines: [Orders::line(parties: [Orders::partyOnLine(RoleInOrder::PAYER)])]),
            'PAYER role is only allowed at order level, found: 1 at line level',
        ];
    }

    /** @param \Closure(): CreateOrder $command */
    #[Test]
    #[DataProvider('refused_new_order_provider')]
    public function the_role_policy_of_the_process_applies_to_a_new_order_and_its_lines(\Closure $command, string $reason): void
    {
        $ecotone = OrderingTestSupport::bootstrap(roles: new RoleValidationPolicyLocator(
            [Orders::PROCESS => new OrderLevelRolePolicy()],
            [Orders::PROCESS => new OrderLineLevelRolePolicy()],
        ));

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage($reason);

        $this->orders($ecotone)->createOrder($command());
    }

    #[Test]
    public function a_blank_reason_is_no_reason_to_remove_a_line_of_a_confirmed_order(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = OrderId::random();
        $lineId = OrderLineId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId, lines: [Orders::line($lineId), Orders::line()]));
        $this->orders($ecotone)->confirm($orderId);

        $this->expectExceptionMessage('A line of a confirmed order is removed only with a reason');

        $this->orders($ecotone)->removeLine(new RemoveLine($orderId, $lineId, '  '));
    }

    #[Test]
    public function a_partly_completed_fulfillment_keeps_the_order_processing(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = $this->confirmedOrder($ecotone);

        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::PARTIALLY_COMPLETED));

        self::assertSame(OrderStatus::PROCESSING, $this->orders($ecotone)->stateOf($orderId)->status);
    }

    #[Test]
    public function the_lines_left_after_a_removal_are_a_list(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = OrderId::random();
        $first = OrderLineId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId, lines: [Orders::line($first), $second = Orders::line()]));

        $this->orders($ecotone)->removeLine(new RemoveLine($orderId, $first));

        self::assertEquals([$second], $this->orders($ecotone)->linesOf($orderId));
    }

    #[Test]
    public function lines_of_an_order_being_processed_are_not_changed(): void
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $orderId = OrderId::random();
        $lineId = OrderLineId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId, lines: [Orders::line($lineId), Orders::line()]));
        $this->orders($ecotone)->confirm($orderId);
        $this->orders($ecotone)->updateFulfillmentState(new UpdateFulfillmentState($orderId, FulfillmentStatus::IN_PROGRESS));

        $this->expectException(\ArchIM\Ordering\PublishedLanguage\Exception\CannotModifyLinesException::class);
        $this->expectExceptionMessage('Cannot modify lines in status: PROCESSING');

        $this->orders($ecotone)->removeLine(new RemoveLine($orderId, $lineId, 'customer withdrew it'));
    }

    private function confirmedOrder(FlowTestSupport $ecotone): OrderId
    {
        $orderId = OrderId::random();
        $this->orders($ecotone)->createOrder(Orders::create($orderId));
        $this->orders($ecotone)->confirm($orderId);

        return $orderId;
    }

    private function orders(FlowTestSupport $ecotone): OrderGateway
    {
        return $ecotone->getGateway(OrderGateway::class);
    }

    /** @return list<PublicEvent> */
    private function published(FlowTestSupport $ecotone): array
    {
        return array_values(array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof PublicEvent));
    }
}
