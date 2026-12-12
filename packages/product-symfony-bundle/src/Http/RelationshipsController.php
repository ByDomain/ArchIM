<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Http;

use ArchIM\Product\PublishedLanguage\Command\AddProductRelationship;
use ArchIM\Product\PublishedLanguage\Command\InvalidateProductRelationship;
use ArchIM\Product\PublishedLanguage\ProductRelationshipGateway;
use ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ArchIM\Product\ReadModel\ProductQueriesGateway;
use ArchIM\Product\ReadModel\ProductRelationshipRecord;
use ArchIM\Product\Relationship\ProductRelationshipType;
use ArchIM\ProductSymfonyBundle\Security\ProductPermissions;
use ArchIM\Quantity\Quantity;
use ArchIM\Quantity\Unit;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\Conflict;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use ArchIM\Validity;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Relationships between products, "from TYPE to", under ids clients choose. A relationship is added once: the same
 * relationship again is answered as it is, other data under its id is a conflict. It is ended at a business date, and
 * never lengthened.
 */
final readonly class RelationshipsController
{
    /** The amount of a quantity in Product's published shape (`product.definitions.json#/$defs/quantity`). */
    private const string AMOUNT = '/^[0-9]+(\.[0-9]+)?$/D';

    public function __construct(
        private ProductRelationshipGateway $relationships,
        private ProductQueriesGateway $queries,
        private Definitions $definitions,
        private UrlGeneratorInterface $urls,
    ) {}

    /** `GET /product/v1/relationships/{relationshipId}`: the relationship as it was added, with its validity now. */
    #[IsGranted(ProductPermissions::VIEW)]
    public function relationship(string $relationshipId): JsonResponse
    {
        return new JsonResponse(ProductJson::relationship($this->existing($relationshipId)));
    }

    /**
     * `PUT /product/v1/relationships/{relationshipId}`: `from TYPE to`, valid from `validFrom` to `validTo` (both
     * inclusive, open when not given), as Product's policies allow it.
     */
    #[IsGranted(ProductPermissions::DEFINE)]
    public function add(string $relationshipId, Request $request): JsonResponse
    {
        $id = self::relationshipId($relationshipId, static fn(): MalformedRequest => new MalformedRequest(\sprintf('A relationship id is a UUID, not %s', $relationshipId)));
        $body = JsonBody::of($request);
        $from = DefinitionJson::productIdentifier($body->object('from'));
        $typeName = $body->string('type');
        $type = ProductRelationshipType::tryFrom($typeName) ?? throw new MalformedRequest(\sprintf(
            'Unknown type of a relationship %s; it is one of %s',
            $typeName,
            implode(', ', array_column(ProductRelationshipType::cases(), 'value')),
        ));
        $to = DefinitionJson::productIdentifier($body->object('to'));
        $quantity = ($body->entries()['quantity'] ?? null) === null ? null : self::quantity($body->object('quantity'));
        $validFrom = $body->optionalMoment('validFrom');
        $validTo = $body->optionalMoment('validTo');
        $now = $this->definitions->now();

        // decided anew at every attempt: a relationship another request added meanwhile makes this one a repetition
        $existing = ConcurrentChange::retried(function () use ($id, $from, $type, $to, $quantity, $validFrom, $validTo, $now): ?ProductRelationshipRecord {
            $existing = $this->queries->relationship($id);
            if ($existing === null) {
                $this->relationships->add(new AddProductRelationship($id, $from, $type, $to, $now, $quantity, Validity::between($validFrom, $validTo)));
            }

            return $existing;
        });
        if ($existing === null) {
            return new JsonResponse(ProductJson::relationship($this->existing((string) $id)), Response::HTTP_CREATED, [
                'Location' => $this->urls->generate(ProductRoutes::RELATIONSHIP, ['relationshipId' => (string) $id]),
            ]);
        }
        // a definition is identified by the value of its identifier, whatever its type
        $same = (string) $existing->from === (string) $from
            && $existing->type === $type
            && (string) $existing->to === (string) $to
            && $existing->quantity?->toArray() === $quantity?->toArray()
            && $existing->validFrom == $validFrom
            && $existing->validTo == $validTo;
        if (!$same) {
            throw new Conflict(\sprintf('Relationship %s is already added with other data', $id));
        }

        return new JsonResponse(ProductJson::relationship($existing));
    }

    /**
     * `PUT /product/v1/relationships/{relationshipId}/end`: the relationship holds no more after `validTo` (inclusive).
     * An end only shortens it: one before its start or not before its current end changes nothing.
     */
    #[IsGranted(ProductPermissions::DEFINE)]
    public function end(string $relationshipId, Request $request): Response
    {
        $id = $this->existing($relationshipId)->relationshipId;
        $validTo = JsonBody::of($request)->moment('validTo');
        ConcurrentChange::retried(fn() => $this->relationships->invalidate(new InvalidateProductRelationship($id, $validTo, $this->definitions->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function existing(string $relationshipId): ProductRelationshipRecord
    {
        $notFound = static fn(): NotFoundHttpException => new NotFoundHttpException(\sprintf('Relationship %s does not exist', $relationshipId));

        return $this->queries->relationship(self::relationshipId($relationshipId, $notFound)) ?? throw $notFound();
    }

    /** @param \Closure(): \Throwable $otherwise */
    private static function relationshipId(string $relationshipId, \Closure $otherwise): ProductRelationshipId
    {
        try {
            return ProductRelationshipId::ofString($relationshipId);
        } catch (\InvalidArgumentException) {
            throw $otherwise();
        }
    }

    /**
     * A quantity as Product publishes it: the amount a decimal string, `{"amount": "2", "unit": {…}}`, without exponent,
     * sign or spaces (`Quantity` itself takes any numeric string, and would answer `1e3` as `1000`).
     */
    private static function quantity(JsonBody $quantity): Quantity
    {
        $amount = $quantity->string('amount');
        if (preg_match(self::AMOUNT, $amount) !== 1) {
            throw new MalformedRequest(\sprintf('quantity.amount must be a decimal number such as 2.5, not %s', $amount));
        }
        $unit = $quantity->object('unit');

        return Quantity::of($amount, Unit::of($unit->string('symbol'), $unit->string('name')));
    }
}
