<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Http;

use ArchIM\Product\Product;
use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use ArchIM\Product\ReadModel\ProductQueriesGateway;
use ArchIM\Product\TextualProductIdentifier;
use ArchIM\Product\UuidProductIdentifier;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Ecotone\Modelling\AggregateNotFoundException;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The definition a path names, its draft, and the moment a request is carried out at. */
final readonly class Definitions
{
    public function __construct(
        private ProductDefinitionGateway $definitions,
        private ProductQueriesGateway $queries,
        private EcotoneClockInterface $clock,
    ) {}

    /**
     * The identifier a path names. A definition is identified by the value of its identifier; a UUID is read as one,
     * in lower case whatever case it is written in, anything else as text.
     */
    public static function identifier(string $productId): ProductIdentifier
    {
        return Uuid::isValid($productId) ? UuidProductIdentifier::of($productId) : TextualProductIdentifier::of($productId);
    }

    /** A definition with neither a draft nor a published version does not exist: `404`. */
    public function existing(string $productId): ProductIdentifier
    {
        $id = self::identifier($productId);
        if ($this->queries->versions($id) === []) {
            $this->draftOf($id);
        }

        return $id;
    }

    /**
     * The definition's draft; null when it has none.
     *
     * @throws NotFoundHttpException when the definition does not exist
     */
    public function draftOf(ProductIdentifier $id): ?Product
    {
        try {
            return $this->definitions->draftOf($id);
        } catch (AggregateNotFoundException) {
            throw self::notFound($id);
        }
    }

    /** Now, in UTC, from the kernel's clock. */
    public function now(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone('UTC'));
    }

    public static function notFound(ProductIdentifier $id): NotFoundHttpException
    {
        return new NotFoundHttpException(\sprintf('Definition %s does not exist', $id));
    }
}
