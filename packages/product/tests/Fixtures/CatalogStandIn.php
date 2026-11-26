<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Fixtures;

/**
 * A consumer of Product's public events in another deployment (as Catalog would be): it reads only the payload as it
 * arrives, decoded JSON, and keeps which version of a definition is valid when, with the name and the features it
 * needs to offer it. It reads only the fields it needs, so the contract it depends on is what the schemas require.
 */
final class CatalogStandIn
{
    /** @var array<string, list<array{versionNumber: int, validFrom: string, name: string, kind: string, features: list<string>}>> */
    public array $versions = [];

    /** @var array<string, string> */
    public array $withdrawnFrom = [];

    /** @param array<string, mixed> $payload */
    public function receive(string $publicName, array $payload): void
    {
        match ($publicName) {
            'public.product.product_type_version_published', 'public.product.package_type_version_published' => $this->versions[$payload['id']][] = [
                'versionNumber' => $payload['versionNumber'],
                'validFrom' => $payload['validFrom'],
                'name' => $payload['definition']['name'],
                'kind' => $payload['definition']['kind'],
                'features' => array_column($payload['definition']['features'] ?? [], 'name'),
            ],
            'public.product.product_type_withdrawn', 'public.product.package_type_withdrawn' => $this->withdrawnFrom[$payload['id']] = $payload['withdrawnFrom'],
        };
    }

    /** The name of the version valid at `at`, or null. */
    public function nameAt(string $productId, \DateTimeImmutable $at): ?string
    {
        if (isset($this->withdrawnFrom[$productId]) && new \DateTimeImmutable($this->withdrawnFrom[$productId]) <= $at) {
            return null;
        }
        $valid = array_filter($this->versions[$productId] ?? [], static fn(array $version): bool => new \DateTimeImmutable($version['validFrom']) <= $at);
        usort($valid, static fn(array $a, array $b): int => $b['versionNumber'] <=> $a['versionNumber']);

        return $valid[0]['name'] ?? null;
    }
}
