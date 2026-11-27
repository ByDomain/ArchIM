<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\ReadModel;

use ByDomain\ArchIM\Product\Infrastructure\Converter\StoredValues;
use ByDomain\ArchIM\Product\Infrastructure\Party\KnownParties;
use ByDomain\ArchIM\Product\PartyLink\ProductPartyLinkGraph;
use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Validity;
use Doctrine\DBAL\Connection;
use Interop\Queue\ConnectionFactory;

/** `ProductPartyLinkGraph` over Product's read models and its record of known parties, in the command's transaction. */
final readonly class DbalProductPartyLinkGraph implements ProductPartyLinkGraph
{
    private const string LINKS = ProductPartyLinksProjection::TABLE;

    /** The link `l` overlaps the period from `:validFrom` to `:validTo` (both inclusive, null is open). */
    private const string OVERLAPS = '(CAST(:validFrom AS timestamptz) IS NULL OR l.valid_to IS NULL OR l.valid_to >= CAST(:validFrom AS timestamptz))
        AND (CAST(:validTo AS timestamptz) IS NULL OR l.valid_from IS NULL OR l.valid_from <= CAST(:validTo AS timestamptz))';

    private DbalProductGraph $products;

    public function __construct(private ConnectionFactory $connectionFactory)
    {
        $this->products = new DbalProductGraph($connectionFactory);
    }

    public function isProductPublishedDuring(ProductIdentifier $product, Validity $validity): bool
    {
        return $this->products->isPublishedDuring($product, $validity);
    }

    public function isPartyKnown(PartyId $party): bool
    {
        return $this->connection()->fetchOne('SELECT 1 FROM ' . KnownParties::TABLE . ' WHERE party_id = ?', [(string) $party]) !== false;
    }

    public function overlapping(ProductIdentifier $product, ProductPartyRole $role, PartyId $party, Validity $validity): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT count(*) FROM ' . self::LINKS . ' l WHERE l.product_id = :product AND l.role = :role AND l.party_id = :party AND ' . self::OVERLAPS,
            ['product' => (string) $product, 'role' => $role->name, 'party' => (string) $party, ...StoredValues::validity($validity)],
        );
    }

    public function inRole(ProductIdentifier $product, ProductPartyRole $role, Validity $validity): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT count(*) FROM ' . self::LINKS . ' l WHERE l.product_id = :product AND l.role = :role AND ' . self::OVERLAPS,
            ['product' => (string) $product, 'role' => $role->name, ...StoredValues::validity($validity)],
        );
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
