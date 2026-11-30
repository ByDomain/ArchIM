<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\Fixtures;

/**
 * A consumer of Catalog's public events in another deployment (Syndication, later): it knows only the public names and
 * the JSON payloads. It keeps what each channel offers, by entry, following versions rather than the order of delivery.
 */
final class SyndicationStandIn
{
    /** @var array<string, array{version: int, product: string, channels: list<string>, names: array<string, string>, withdrawn: bool}> */
    public array $entries = [];

    /** @param array<string, mixed> $payload */
    public function receive(string $publicName, array $payload): void
    {
        $known = $this->entries[$payload['id']] ?? null;
        if ($known !== null && $known['version'] >= $payload['version']) {
            return;
        }
        $this->entries[$payload['id']] = match ($publicName) {
            'public.catalog.catalog_entry_published', 'public.catalog.catalog_entry_changed' => [
                'version' => $payload['version'],
                'product' => $payload['product'],
                'channels' => $payload['channels'],
                'names' => array_column($payload['texts'], 'name', 'locale'),
                'withdrawn' => false,
            ],
            'public.catalog.catalog_entry_withdrawn' => ['version' => $payload['version'], 'withdrawn' => true] + ($known ?? ['product' => $payload['product'], 'channels' => [], 'names' => []]),
            default => throw new \InvalidArgumentException('Not followed: ' . $publicName),
        };
    }

    /** @return array<string, string> entry => name in the locale, of the entries offered in the channel */
    public function offeredIn(string $channel, string $locale): array
    {
        $offered = [];
        foreach ($this->entries as $entry => $known) {
            if (!$known['withdrawn'] && \in_array($channel, $known['channels'], true) && isset($known['names'][$locale])) {
                $offered[$entry] = $known['names'][$locale];
            }
        }

        return $offered;
    }
}
