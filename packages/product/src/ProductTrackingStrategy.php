<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

/**
 * Defines how product instances are tracked and identified in the system.
 */
enum ProductTrackingStrategy: string
{
    /**
     * UNIQUE - One-of-a-kind product.
     * Example: Hetfield's guitar, da Vinci's painting.
     */
    case UNIQUE = 'UNIQUE';

    /**
     * INDIVIDUALLY_TRACKED - Each instance uniquely identified.
     * Examples: iPhone, mortgage contract, parcel tracking.
     */
    case INDIVIDUALLY_TRACKED = 'INDIVIDUALLY_TRACKED';

    /**
     * BATCH_TRACKED - Tracked by production batch for quality control.
     * Examples: milk bottles, pharmaceuticals, food products.
     */
    case BATCH_TRACKED = 'BATCH_TRACKED';

    /**
     * INDIVIDUALLY_AND_BATCH_TRACKED - Both individual and batch tracking.
     * Examples: TVs, smartphones (serial + batch for recalls).
     */
    case INDIVIDUALLY_AND_BATCH_TRACKED = 'INDIVIDUALLY_AND_BATCH_TRACKED';

    /**
     * IDENTICAL - Interchangeable items, may or may not create instances.
     * Examples: screws (bulk), rice bags (instance per bag), flour (bulk).
     */
    case IDENTICAL = 'IDENTICAL';

    /** Returns true if each instance must have a unique individual identity. */
    public function isTrackedIndividually(): bool
    {
        return $this === self::UNIQUE
            || $this === self::INDIVIDUALLY_TRACKED
            || $this === self::INDIVIDUALLY_AND_BATCH_TRACKED;
    }

    /** Returns true if instances are tracked by production batch. */
    public function isTrackedByBatch(): bool
    {
        return $this === self::BATCH_TRACKED
            || $this === self::INDIVIDUALLY_AND_BATCH_TRACKED;
    }

    /** Returns true if both individual and batch tracking is required. */
    public function requiresBothTrackingMethods(): bool
    {
        return $this === self::INDIVIDUALLY_AND_BATCH_TRACKED;
    }

    /** Returns true if instances are interchangeable (no unique identity needed). */
    public function isInterchangeable(): bool
    {
        return $this === self::IDENTICAL;
    }
}
