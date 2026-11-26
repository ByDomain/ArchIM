<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\Converter;

use ByDomain\ArchIM\Quantity\Quantity;
use ByDomain\ArchIM\Validity;

/**
 * The stored shape of the values inside Product's private events, shared by the hand-written event converters and the
 * read models. Dates are ISO 8601 with microseconds; an open start or end of a validity is null, as in public events.
 *
 * @internal
 */
final class StoredValues
{
    public const string DATE_FORMAT = 'Y-m-d\TH:i:s.uP';

    public static function date(\DateTimeImmutable $date): string
    {
        return $date->format(self::DATE_FORMAT);
    }

    public static function toDate(string $date): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat(self::DATE_FORMAT, $date) ?: throw new \InvalidArgumentException('Not a stored date: ' . $date);
    }

    /** @return array{validFrom: ?string, validTo: ?string} */
    public static function validity(Validity $validity): array
    {
        return [
            'validFrom' => $validity->validFrom == Validity::always()->validFrom ? null : self::date($validity->validFrom),
            'validTo' => $validity->validTo == Validity::always()->validTo ? null : self::date($validity->validTo),
        ];
    }

    /** @param array{validFrom: ?string, validTo: ?string} $validity */
    public static function toValidity(array $validity): Validity
    {
        return Validity::between(
            $validity['validFrom'] === null ? null : self::toDate($validity['validFrom']),
            $validity['validTo'] === null ? null : self::toDate($validity['validTo']),
        );
    }

    /** @return array{amount: string, unit: array{symbol: string, name: string}}|null */
    public static function quantity(?Quantity $quantity): ?array
    {
        return $quantity?->toArray();
    }

    /** @param array{amount: string, unit: array{symbol: string, name: string}}|null $quantity */
    public static function toQuantity(?array $quantity): ?Quantity
    {
        return $quantity === null ? null : Quantity::fromArray($quantity);
    }
}
