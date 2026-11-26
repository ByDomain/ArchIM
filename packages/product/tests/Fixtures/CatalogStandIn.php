<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Fixtures;

/**
 * A consumer of Product's public events in another deployment (as Catalog would be): it reads only the payload as it
 * arrives, decoded JSON, and keeps which version of a definition is valid when, with the name and the features it
 * needs to offer it, and how products relate. It reads only the fields it needs, so the contract it depends on is what the schemas require.
 */
final class CatalogStandIn
{
    /** @var array<string, list<array{versionNumber: int, validFrom: string, name: string, kind: string, features: list<string>}>> */
    public array $versions = [];

    /** @var array<string, string> */
    public array $withdrawnFrom = [];

    /** @var array<string, array{from: string, type: string, to: string, symmetric: bool, quantity: ?string, validTo: ?string}> */
    public array $relationships = [];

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
            'public.product.product_relationship_added' => $this->relationships[$payload['id']] = [
                'from' => $payload['from']['value'],
                'type' => $payload['type'],
                'to' => $payload['to']['value'],
                'symmetric' => $payload['symmetric'],
                'quantity' => $payload['quantity']['amount'] ?? null,
                'validTo' => $payload['validTo'],
            ],
            'public.product.product_relationship_invalidated' => $this->relationships[$payload['id']]['validTo'] = $payload['validTo'],
        };
    }

    /**
     * Products related to `productId` by `type` (from either side for a symmetric one), ignoring validity.
     *
     * @return list<string>
     */
    public function related(string $productId, string $type): array
    {
        $related = [];
        foreach ($this->relationships as $relationship) {
            if ($relationship['type'] !== $type) {
                continue;
            }
            if ($relationship['from'] === $productId) {
                $related[] = $relationship['to'];
            } elseif ($relationship['symmetric'] && $relationship['to'] === $productId) {
                $related[] = $relationship['from'];
            }
        }

        return $related;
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
