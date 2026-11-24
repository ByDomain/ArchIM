<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\Repository;

class InvalidProductConfigurationException extends \LogicException
{
    public static function fileNotFound(string $filePath): self
    {
        return new self(sprintf('Product configuration file not found: %s', $filePath));
    }

    public static function registryNotFound(string $filePath): self
    {
        return new self(sprintf('Product configuration registry not found: %s', $filePath));
    }
}
