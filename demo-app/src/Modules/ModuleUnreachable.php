<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Modules;

/** A module could not be reached at the address the demo is configured with: it is not deployed, or not running. */
final class ModuleUnreachable extends \RuntimeException
{
    public function __construct(
        public readonly string $module,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(\sprintf('%s cannot be reached', $module), 0, $previous);
    }
}
