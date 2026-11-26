<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage\Exception;

use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\ProductKind;

/** A change of a definition its lifecycle does not allow. */
final class DefinitionException extends \DomainException
{
    public static function kindChanged(ProductIdentifier $productId, ProductKind $kind): self
    {
        return new self(\sprintf('Definition %s defines a %s; its kind cannot change.', $productId, $kind->value));
    }

    public static function noDraft(ProductIdentifier $productId): self
    {
        return new self(\sprintf('Definition %s has no draft.', $productId));
    }

    public static function notPublished(ProductIdentifier $productId): self
    {
        return new self(\sprintf('Definition %s has no published version.', $productId));
    }

    public static function withdrawn(ProductIdentifier $productId): self
    {
        return new self(\sprintf('Definition %s is withdrawn.', $productId));
    }

    public static function notAfterLatestVersion(ProductIdentifier $productId, \DateTimeImmutable $date, \DateTimeImmutable $latestValidFrom): self
    {
        return new self(\sprintf(
            'Definition %s: %s is not after %s, the start of its latest version; a published version is never changed.',
            $productId,
            $date->format(\DATE_ATOM),
            $latestValidFrom->format(\DATE_ATOM),
        ));
    }
}
