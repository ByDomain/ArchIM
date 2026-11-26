<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Fixture;

/**
 * A consumer of Party's public events in another deployment (as CRM or Catalog would be): it reads only the payload as
 * it arrives, decoded JSON, and keeps who a party is and how to reach it. It reads only the fields it needs, so the
 * contract it depends on is what the schemas require.
 */
final class PartyDirectoryConsumer
{
    /** @var array<string, array{name: ?string, roles: list<string>, identifiers: array<string, string>, addresses: array<string, array<string, string>>}> */
    public array $parties = [];

    /** @var array<string, array{from: string, to: string, name: string, validTo: ?string}> */
    public array $relationships = [];

    /** @param array<string, mixed> $payload */
    public function receive(string $publicName, array $payload): void
    {
        $party = $payload['partyId'] ?? $payload['id'];
        match ($publicName) {
            'public.party.person_registered' => $this->register($party, trim($payload['firstName'] . ' ' . $payload['lastName']), $payload['roles'], $payload['registeredIdentifiers']),
            'public.party.organization_registered' => $this->register($party, $this->generalName($payload['names']), $payload['roles'], $payload['registeredIdentifiers']),
            'public.party.personal_data_updated' => $this->parties[$party]['name'] = trim($payload['firstName'] . ' ' . $payload['lastName']),
            'public.party.organization_name_changed' => $payload['use'] === 'general' ? $this->parties[$party]['name'] = $payload['name'] : null,
            'public.party.role_added' => $this->parties[$party]['roles'][] = $payload['role'],
            'public.party.role_removed' => $this->parties[$party]['roles'] = array_values(array_diff($this->parties[$party]['roles'] ?? [], [$payload['role']])),
            'public.party.registered_identifier_added' => $this->parties[$party]['identifiers'][$payload['type']] = $payload['value'],
            'public.party.registered_identifier_removed' => $this->removeIdentifier($party, $payload['type']),
            'public.party.address_defined', 'public.party.address_updated' => $this->parties[$party]['addresses'][$payload['addressId']] = ['type' => $payload['type'], ...$payload['details']],
            'public.party.address_removed' => $this->removeAddress($party, $payload['addressId']),
            'public.party.relationship_added' => $this->relationships[$payload['id']] = ['from' => $payload['fromPartyId'], 'to' => $payload['toPartyId'], 'name' => $payload['name'], 'validTo' => $payload['validTo']],
            'public.party.relationship_invalidated' => $this->relationships[$payload['id']]['validTo'] = $payload['validTo'],
            'public.party.personal_data_erased' => $this->erase($party),
            'public.party.capability_added', 'public.party.capability_invalidated' => null,
        };
    }

    /**
     * @param list<string> $roles
     * @param list<array{type: string, value: string}> $identifiers
     */
    private function register(string $party, ?string $name, array $roles, array $identifiers): void
    {
        $this->parties[$party] = ['name' => $name, 'roles' => $roles, 'identifiers' => array_column($identifiers, 'value', 'type'), 'addresses' => []];
    }

    /** @param list<array{name: string, use: string}> $names */
    private function generalName(array $names): ?string
    {
        return array_find($names, static fn(array $name): bool => $name['use'] === 'general')['name'] ?? null;
    }

    /** A consumer erases everything it copied about the person; the party id may stay, it identifies nobody. */
    private function erase(string $party): void
    {
        $this->parties[$party] = ['name' => null, 'roles' => $this->parties[$party]['roles'] ?? [], 'identifiers' => [], 'addresses' => []];
    }

    private function removeIdentifier(string $party, string $type): void
    {
        unset($this->parties[$party]['identifiers'][$type]);
    }

    private function removeAddress(string $party, string $addressId): void
    {
        unset($this->parties[$party]['addresses'][$addressId]);
    }
}
