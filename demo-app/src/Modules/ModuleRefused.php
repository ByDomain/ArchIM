<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Modules;

/** A module answered a call with an error: its status and the problem it described (RFC 9457), as it gave them. */
final class ModuleRefused extends \RuntimeException
{
    /** @param array<string, mixed> $problem */
    public function __construct(
        public readonly string $module,
        public readonly int $status,
        public readonly array $problem,
    ) {
        $detail = $problem['detail'] ?? $problem['title'] ?? null;
        parent::__construct(\sprintf('%s answered %d%s', $module, $status, \is_string($detail) ? ': ' . $detail : ''));
    }

    public function type(): string
    {
        $type = $this->problem['type'] ?? 'about:blank';

        return \is_string($type) ? $type : 'about:blank';
    }
}
