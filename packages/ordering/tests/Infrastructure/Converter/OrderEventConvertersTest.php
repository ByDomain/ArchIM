<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Infrastructure\Converter;

use ByDomain\ArchIM\Messaging\PublicEvent;
use ByDomain\ArchIM\Messaging\Reply\ReplyTo;
use ByDomain\ArchIM\Ordering\Fixture\Orderer;
use ByDomain\ArchIM\Ordering\Fixture\Orders;
use ByDomain\ArchIM\Ordering\OrderingTestSupport;
use ByDomain\ArchIM\Ordering\PublishedLanguage\AddLine;
use ByDomain\ArchIM\Ordering\PublishedLanguage\FulfillmentStatus;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Issue;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderGateway;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLineId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\RemoveLine;
use ByDomain\ArchIM\Ordering\PublishedLanguage\UpdateFulfillmentState;
use Ecotone\Modelling\Attribute\NamedEvent;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Every private event of Ordering survives the event store: converted to an array, stored as JSON, read back equal. */
final class OrderEventConvertersTest extends TestCase
{
    #[Test]
    public function every_private_event_survives_the_event_store_shape(): void
    {
        $events = $this->everyKindOfEvent();
        $stored = [];

        foreach ($events as $event) {
            $array = json_decode(json_encode($this->toArray($event), \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION), true, flags: \JSON_THROW_ON_ERROR);
            self::assertEquals($event, $this->fromArray($event::class, $array), $event::class);
            $stored[] = $event::class;
        }

        self::assertEqualsCanonicalizing($this->privateEventClasses(), array_values(array_unique($stored)), 'every private event has to be covered');
    }

    /** @return list<object> */
    private function everyKindOfEvent(): array
    {
        $ecotone = OrderingTestSupport::bootstrap();
        $ecotone->withStateFor(new Orderer('case-1'));
        $orders = $ecotone->getGateway(OrderGateway::class);
        $replyTo = new ReplyTo(Orderer::ORDER_FINISHED, ['ordererId' => 'case-1'], ['attempt' => '1'], 'crm');

        $failed = OrderId::random();
        $lineToRemove = OrderLineId::random();
        $orders->createOrder(Orders::create($failed, $replyTo, lines: [Orders::line(parties: [Orders::contactOnLine()])]));
        $orders->addLine(new AddLine($failed, Orders::line($lineToRemove), 'second visit'));
        $orders->confirm($failed);
        $orders->removeLine(new RemoveLine($failed, $lineToRemove, 'customer withdrew it'));
        $orders->updateFulfillmentState(new UpdateFulfillmentState($failed, FulfillmentStatus::FAILED, [Issue::error('PARTNER_UNAVAILABLE', new \DateTimeImmutable('2026-11-25T10:00:00+00:00'), ['region' => 'PL-MA'])]));

        $cancelled = OrderId::random();
        $orders->createOrder(Orders::create($cancelled));
        $orders->cancel($cancelled);

        return array_values(array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => !$event instanceof PublicEvent));
    }

    /** @return array<string, mixed> */
    private function toArray(object $event): array
    {
        foreach ($this->converters() as $converter) {
            foreach (new \ReflectionObject($converter)->getMethods() as $method) {
                $type = $method->getParameters()[0]?->getType();
                if ($type instanceof \ReflectionNamedType && $type->getName() === $event::class) {
                    return $method->invoke($converter, $event);
                }
            }
        }

        self::fail('No converter from ' . $event::class);
    }

    /** @param array<string, mixed> $array */
    private function fromArray(string $class, array $array): object
    {
        foreach ($this->converters() as $converter) {
            foreach (new \ReflectionObject($converter)->getMethods() as $method) {
                $return = $method->getReturnType();
                if ($return instanceof \ReflectionNamedType && $return->getName() === $class) {
                    return $method->invoke($converter, $array);
                }
            }
        }

        self::fail('No converter to ' . $class);
    }

    /** @return list<object> */
    private function converters(): array
    {
        return [new OrderEventConverters(), new OrderReachedFinalStateConverter()];
    }

    /** @return list<class-string> */
    private function privateEventClasses(): array
    {
        $classes = [];
        foreach (glob(__DIR__ . '/../../../src/Event/*.php') as $file) {
            $class = 'ByDomain\ArchIM\Ordering\Event\\' . basename($file, '.php');
            if (new \ReflectionClass($class)->getAttributes(NamedEvent::class) !== []) {
                $classes[] = $class;
            }
        }

        return $classes;
    }
}
