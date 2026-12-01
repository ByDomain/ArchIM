<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Fixtures;

/**
 * A consumer of CRM's public events in another deployment (a reporting module, later): it knows only the public names
 * and the JSON payloads, counts the interactions with each party and knows whom it may send a newsletter, following
 * versions rather than the order of delivery.
 */
final class TeamStandIn
{
    /** @var array<string, array{version: int, about: string, kind: string, retracted: bool}> */
    public array $interactions = [];

    /** @var array<string, array{version: int, party: string, purpose: string, channel: string, given: bool}> */
    public array $consents = [];

    /** @param array<string, mixed> $payload */
    public function receive(string $publicName, array $payload): void
    {
        if (str_starts_with($publicName, 'public.crm.consent_')) {
            $this->receiveConsent($publicName, $payload);

            return;
        }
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

    /** @return list<string> the parties whose consent for the purpose through the channel is given, as last heard */
    public function given(string $purpose, string $channel): array
    {
        $given = [];
        foreach ($this->consents as $consent) {
            if ($consent['given'] && $consent['purpose'] === $purpose && $consent['channel'] === $channel) {
                $given[] = $consent['party'];
            }
        }

        return $given;
    }

    /** @param array<string, mixed> $payload */
    private function receiveConsent(string $publicName, array $payload): void
    {
        $known = $this->consents[$payload['id']] ?? null;
        if ($known !== null && $known['version'] >= $payload['version']) {
            return;
        }
        $this->consents[$payload['id']] = ['version' => $payload['version'], 'party' => $payload['party'], 'purpose' => $payload['purpose'], 'channel' => $payload['channel'], 'given' => match ($publicName) {
            'public.crm.consent_given' => true,
            'public.crm.consent_withdrawn' => false,
            default => throw new \InvalidArgumentException('Not followed: ' . $publicName),
        }];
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
