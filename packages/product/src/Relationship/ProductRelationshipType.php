<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Relationship;

/**
 * The closed vocabulary of relationships between products, owned by Product. A relationship is directed from `from` to
 * `to`, read as "from TYPE to": a pen CONSISTS_OF a refill, a refill is a SPARE_PART_FOR the pen, model 2023 is
 * REPLACED_BY model 2024.
 */
enum ProductRelationshipType: string
{
    // commercial (the Product archetype)
    case UPGRADABLE_TO = 'UPGRADABLE_TO';
    case SUBSTITUTED_BY = 'SUBSTITUTED_BY';
    case REPLACED_BY = 'REPLACED_BY';
    case COMPLEMENTED_BY = 'COMPLEMENTED_BY';
    case COMPATIBLE_WITH = 'COMPATIBLE_WITH';
    case INCOMPATIBLE_WITH = 'INCOMPATIBLE_WITH';

    // structural (ArchIM)
    case CONSISTS_OF = 'CONSISTS_OF';
    case SPARE_PART_FOR = 'SPARE_PART_FOR';
    case ACCESSORY_FOR = 'ACCESSORY_FOR';

    /** Holds in both directions; the read model shows it from both products. */
    public function isSymmetric(): bool
    {
        return $this === self::COMPATIBLE_WITH || $this === self::INCOMPATIBLE_WITH;
    }

    public function isStructural(): bool
    {
        return \in_array($this, [self::CONSISTS_OF, self::SPARE_PART_FOR, self::ACCESSORY_FOR], true);
    }

    /** Only a composition says how many of the component one assembly needs. */
    public function requiresQuantity(): bool
    {
        return $this === self::CONSISTS_OF;
    }

    /** A chain of these must never lead back to where it started. */
    public function forbidsCycles(): bool
    {
        return \in_array($this, [self::CONSISTS_OF, self::UPGRADABLE_TO, self::REPLACED_BY], true);
    }
}
