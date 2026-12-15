<?php

declare(strict_types=1);

namespace ArchIM\OrderingSymfonyBundle\Http;

use ArchIM\Ordering\PublishedLanguage\AddLine;
use ArchIM\Ordering\PublishedLanguage\CreateOrder;
use ArchIM\Ordering\PublishedLanguage\Exception\OrderingException;
use ArchIM\Ordering\PublishedLanguage\OrderGateway;
use ArchIM\Ordering\PublishedLanguage\OrderId;
use ArchIM\Ordering\PublishedLanguage\OrderLine;
use ArchIM\Ordering\PublishedLanguage\OrderLineId;
use ArchIM\Ordering\PublishedLanguage\OrderQueriesGateway;
use ArchIM\Ordering\PublishedLanguage\OrderStatus;
use ArchIM\Ordering\PublishedLanguage\OrderSummary;
use ArchIM\Ordering\PublishedLanguage\Query\FindOrders;
use ArchIM\Ordering\PublishedLanguage\RemoveLine;
use ArchIM\Ordering\PublishedLanguage\RoleInOrder;
use ArchIM\OrderingSymfonyBundle\Security\OrderingPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\Conflict;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Orders over HTTP, under ids clients choose. The first `PUT` places an order, a draft of a process, with its parties
 * and the lines it starts with; the same order again places nothing, and whose order of which process it is never
 * changes. Lines are added to a draft under ids clients choose, and removed from a draft or, with a reason, from a
 * confirmed order. A draft is confirmed, and an order cancelled; again, nothing changes. Its fulfiller reports how its
 * fulfillment goes over the Distributed Bus, not here.
 *
 * What Ordering refuses in the state an order is in (a line added to a confirmed order, a cancelled order confirmed) is
 * answered `422` as a refusal.
 */
final readonly class OrdersController
{
    public function __construct(
        private OrderGateway $orders,
        private OrderQueriesGateway $queries,
        private UrlGeneratorInterface $urls,
    ) {}

    /** `GET /ordering/v1/orders/{orderId}`: the order as it stands. */
    #[IsGranted(OrderingPermissions::VIEW)]
    public function order(string $orderId): JsonResponse
    {
        return new JsonResponse(OrderJson::order($this->existing($orderId)));
    }

    /**
     * `GET /ordering/v1/orders`: the orders, by their ids; those of a `party` at order level, in a `role`, of a
     * `process`, in a `status`, each when given.
     */
    #[IsGranted(OrderingPermissions::VIEW)]
    public function orders(Request $request): JsonResponse
    {
        $query = JsonBody::ofQuery($request);
        $role = $query->optionalString('role');
        $status = $query->optionalString('status');

        return new JsonResponse(OrderJson::orders($this->queries->find(new FindOrders(
            $query->optionalString('party'),
            $role === null ? null : self::read(static fn(): RoleInOrder => RoleInOrder::of($role)),
            $query->optionalString('process'),
            $status === null ? null : OrderStatus::tryFrom($status) ?? throw new MalformedRequest(\sprintf('"%s" is not a status of an order: %s', $status, implode(', ', array_map(static fn(OrderStatus $status): string => $status->value, OrderStatus::cases())))),
        ))));
    }

    /**
     * `PUT /ordering/v1/orders/{orderId}`: an order of the process `processId` placed with its `parties` and the `lines`
     * it starts with. Again, with the same process and parties and lines the order holds as they are, nothing changes.
     */
    #[IsGranted(OrderingPermissions::ORDER)]
    public function put(string $orderId, Request $request): JsonResponse
    {
        $id = self::orderId($orderId, static fn(): MalformedRequest => new MalformedRequest(\sprintf('An order id is a UUID, not %s', $orderId)));
        $body = JsonBody::of($request);
        $process = $body->string('processId');
        $parties = OrderJson::parties($body);
        $lines = OrderJson::lines($body);

        // decided anew at every attempt: an order another request placed meanwhile is compared instead
        $existing = self::refused(fn(): ?OrderSummary => ConcurrentChange::retried(function () use ($id, $process, $parties, $lines): ?OrderSummary {
            $existing = $this->queries->order($id);
            if ($existing === null) {
                $this->orders->createOrder(new CreateOrder($id, $lines, $parties, $process));

                return null;
            }
            if ($existing->processId !== $process) {
                throw new Conflict(\sprintf('Order %s is of the process %s; the process of an order never changes', $id, $existing->processId));
            }
            if (!OrderJson::sameParties($parties, $existing->parties)) {
                throw new Conflict(\sprintf('Order %s was placed with other parties; the parties of an order never change', $id));
            }
            foreach ($lines as $line) {
                if (!self::holds($existing, $line)) {
                    throw new Conflict(\sprintf('Order %s holds no line %s as sent; its lines change one by one, under their own paths', $id, $line->id));
                }
            }

            return $existing;
        }));

        return new JsonResponse(
            OrderJson::order($this->existing((string) $id)),
            $existing === null ? Response::HTTP_CREATED : Response::HTTP_OK,
            $existing === null ? ['Location' => $this->urls->generate(OrderingRoutes::ORDER, ['orderId' => (string) $id])] : [],
        );
    }

    /** `GET /ordering/v1/orders/{orderId}/lines/{lineId}`: the line as the order holds it. */
    #[IsGranted(OrderingPermissions::VIEW)]
    public function line(string $orderId, string $lineId): JsonResponse
    {
        return new JsonResponse($this->existingLine($this->existing($orderId), $lineId)->toArray());
    }

    /**
     * `PUT /ordering/v1/orders/{orderId}/lines/{lineId}`: a line added to a draft, with the `reason` for it when given.
     * Again, the same line changes nothing; a line is never changed, but removed and another added.
     */
    #[IsGranted(OrderingPermissions::ORDER)]
    public function putLine(string $orderId, string $lineId, Request $request): JsonResponse
    {
        $order = $this->existing($orderId)->orderId;
        $body = JsonBody::of($request);
        $line = OrderJson::line(self::lineId($lineId, static fn(): MalformedRequest => new MalformedRequest(\sprintf('A line id is a UUID, not %s', $lineId))), $body);
        $reason = $body->optionalString('reason');

        $added = self::refused(fn(): bool => ConcurrentChange::retried(function () use ($order, $line, $reason): bool {
            $existing = $this->existing((string) $order);
            if (self::holds($existing, $line)) {
                return false;
            }
            if (self::lineOf($existing, $line->id) !== null) {
                throw new Conflict(\sprintf('Order %s holds another line %s; a line is never changed, but removed and another added', $order, $line->id));
            }
            $this->orders->addLine(new AddLine($order, $line, $reason));

            return true;
        }));

        return new JsonResponse(
            $this->existingLine($this->existing((string) $order), (string) $line->id)->toArray(),
            $added ? Response::HTTP_CREATED : Response::HTTP_OK,
            $added ? ['Location' => $this->urls->generate(OrderingRoutes::LINE, ['orderId' => (string) $order, 'lineId' => (string) $line->id])] : [],
        );
    }

    /**
     * `DELETE /ordering/v1/orders/{orderId}/lines/{lineId}`: the line removed, from a confirmed order only with a
     * `reason` (in the query); a line the order does not hold is removed already.
     */
    #[IsGranted(OrderingPermissions::ORDER)]
    public function removeLine(string $orderId, string $lineId, Request $request): Response
    {
        $order = $this->existing($orderId)->orderId;
        $reason = JsonBody::ofQuery($request)->optionalString('reason');
        if (!Uuid::isValid($lineId)) {
            return new Response(status: Response::HTTP_NO_CONTENT);
        }
        $line = OrderLineId::ofString($lineId);

        self::refused(fn() => ConcurrentChange::retried(function () use ($order, $line, $reason): void {
            if (self::lineOf($this->existing((string) $order), $line) !== null) {
                $this->orders->removeLine(new RemoveLine($order, $line, $reason));
            }
        }));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** `PUT /ordering/v1/orders/{orderId}/confirmation`: the draft confirmed; an order confirmed before stays as it is. */
    #[IsGranted(OrderingPermissions::ORDER)]
    public function confirm(string $orderId): Response
    {
        $order = $this->existing($orderId)->orderId;
        self::refused(fn() => ConcurrentChange::retried(function () use ($order): void {
            $status = $this->existing((string) $order)->status;
            if ($status === OrderStatus::DRAFT || $status === OrderStatus::CANCELLED) {
                $this->orders->confirm($order);
            }
        }));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** `PUT /ordering/v1/orders/{orderId}/cancellation`: the order cancelled; a cancelled one stays as it is. */
    #[IsGranted(OrderingPermissions::ORDER)]
    public function cancel(string $orderId): Response
    {
        $order = $this->existing($orderId)->orderId;
        self::refused(fn() => ConcurrentChange::retried(function () use ($order): void {
            if ($this->existing((string) $order)->status !== OrderStatus::CANCELLED) {
                $this->orders->cancel($order);
            }
        }));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** The order the path names: `404` when none was placed under its id. */
    private function existing(string $orderId): OrderSummary
    {
        $notFound = static fn(): NotFoundHttpException => new NotFoundHttpException(\sprintf('Order %s does not exist', $orderId));

        return $this->queries->order(self::orderId($orderId, $notFound)) ?? throw $notFound();
    }

    private function existingLine(OrderSummary $order, string $lineId): OrderLine
    {
        $notFound = static fn(): NotFoundHttpException => new NotFoundHttpException(\sprintf('Order %s holds no line %s', $order->orderId, $lineId));

        return self::lineOf($order, self::lineId($lineId, $notFound)) ?? throw $notFound();
    }

    private static function holds(OrderSummary $order, OrderLine $line): bool
    {
        $held = self::lineOf($order, $line->id);

        return $held !== null && OrderJson::sameLine($line, $held);
    }

    private static function lineOf(OrderSummary $order, OrderLineId $id): ?OrderLine
    {
        return array_find($order->lines, static fn(OrderLine $line): bool => $line->id->equals($id));
    }

    /** @param \Closure(): \Throwable $otherwise thrown when the path holds no UUID */
    private static function orderId(string $orderId, \Closure $otherwise): OrderId
    {
        if (!Uuid::isValid($orderId)) {
            throw $otherwise();
        }

        return OrderId::ofString($orderId);
    }

    /** @param \Closure(): \Throwable $otherwise thrown when the path holds no UUID */
    private static function lineId(string $lineId, \Closure $otherwise): OrderLineId
    {
        if (!Uuid::isValid($lineId)) {
            throw $otherwise();
        }

        return OrderLineId::ofString($lineId);
    }

    /**
     * What Ordering refuses in the state an order is in is a refusal of the API (`422`).
     *
     * @template T
     *
     * @param \Closure(): T $change
     *
     * @return T
     */
    private static function refused(\Closure $change): mixed
    {
        try {
            return $change();
        } catch (OrderingException $refused) {
            throw new \DomainException($refused->getMessage(), 0, $refused);
        }
    }

    /**
     * A value of a form Ordering defines, read from the query: not of that form, the request is malformed.
     *
     * @template T
     *
     * @param \Closure(): T $read
     *
     * @return T
     */
    private static function read(\Closure $read): mixed
    {
        try {
            return $read();
        } catch (\InvalidArgumentException $malformed) {
            throw new MalformedRequest($malformed->getMessage(), $malformed);
        }
    }
}
