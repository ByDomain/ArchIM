<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Fixtures;

/**
 * A consumer of CRM's public events in another deployment (a reporting module, later): it knows only the public names
 * and the JSON payloads and counts the interactions with each party, following versions rather than the order of
 * delivery.
 */
final class TeamStandIn
{
    /** @var array<string, array{version: int, about: string, kind: string, retracted: bool}> */
    public array $interactions = [];

    /** @param array<string, mixed> $payload */
    public function receive(string $publicName, array $payload): void
    {
        $known = $this->interactions[$payload['id']] ?? null;
        if ($known !== null && $known['version'] >= $payload['version']) {
            return;
        }
        $this->interactions[$payload['id']] = match ($publicName) {
            'public.crm.interaction_recorded', 'public.crm.interaction_amended' => ['version' => $payload['version'], 'about' => $payload['about'], 'kind' => $payload['kind'], 'retracted' => false],
            'public.crm.interaction_retracted' => ['version' => $payload['version'], 'about' => $payload['about'], 'kind' => $known['kind'] ?? '', 'retracted' => true],
            default => throw new \InvalidArgumentException('Not followed: ' . $publicName),
        };
    }

    /** @return array<string, string> interaction => kind, of the interactions about the party not retracted */
    public function with(string $party): array
    {
        $with = [];
        foreach ($this->interactions as $id => $known) {
            if (!$known['retracted'] && $known['about'] === $party) {
                $with[$id] = $known['kind'];
            }
        }

        return $with;
    }
}
