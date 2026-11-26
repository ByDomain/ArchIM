<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party;

use ByDomain\ArchIM\Modelling\Attribute\WithProtectedAggregateVersioning;
use ByDomain\ArchIM\Party\Event\RegisteredIdentifierAdded;
use ByDomain\ArchIM\Party\Event\RegisteredIdentifierRemoved;
use ByDomain\ArchIM\Party\Event\RoleAdded;
use ByDomain\ArchIM\Party\Event\RoleRemoved;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRole;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveRole;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierDefiningPolicy\RegisteredIdentifierDefiningPolicy;
use ByDomain\ArchIM\Party\Roles\Role;
use Ecotone\Modelling\Attribute\EventSourcingHandler;
use Ecotone\Modelling\Attribute\Identifier;

abstract class Party
{
    use WithProtectedAggregateVersioning;

    final public const string STREAM = self::AGGREGATE_TYPE;
    final public const string AGGREGATE_TYPE = 'party';

    #[Identifier]
    protected PartyId $partyId;

    /** @var Role[] */
    protected array $roles;

    /** @var RegisteredIdentifier[] */
    protected array $registeredIdentifiers;

    public function id(): PartyId
    {
        return $this->partyId;
    }

    /** @return Role[] */
    public function roles(): array
    {
        return $this->roles;
    }

    /** @return RegisteredIdentifier[] */
    public function registeredIdentifiers(): array
    {
        return $this->registeredIdentifiers;
    }

    public function equals(mixed $other): bool
    {
        if (!$other instanceof self) {
            return false;
        }

        return $this->partyId->equals($other->partyId);
    }

    #[EventSourcingHandler]
    public function applyRegisteredIdentifierWasAdded(RegisteredIdentifierAdded $event): void
    {
        $this->registeredIdentifiers[] = $event->registeredIdentifier;
    }

    #[EventSourcingHandler]
    public function applyRegisteredIdentifierWasRemoved(RegisteredIdentifierRemoved $event): void
    {
        $key = $event->registeredIdentifier->type()->value . ':' . (string) $event->registeredIdentifier;
        $this->registeredIdentifiers = array_values(
            array_filter(
                $this->registeredIdentifiers,
                static fn(RegisteredIdentifier $i) => $key !== $i->type()->value . ':' . (string) $i,
            ),
        );
    }

    #[EventSourcingHandler]
    public function applyRoleWasAdded(RoleAdded $event): void
    {
        $this->roles[] = $event->role;
    }

    #[EventSourcingHandler]
    public function applyRoleWasRemoved(RoleRemoved $event): void
    {
        $this->roles = array_values(
            array_filter(
                $this->roles,
                static fn(Role $r) => !$r->equals($event->role),
            ),
        );
    }

    protected function addRole(AddRole $command): array
    {
        if (array_any($this->roles(), fn($existingRole) => $existingRole->equals($command->role))) {
            return [];
        }

        return [new RoleAdded($this->partyId, $command->role, $command->addedAt)];
    }

    protected function addRegisteredIdentifier(AddRegisteredIdentifier $command, RegisteredIdentifierDefiningPolicy $policy): array
    {
        if (!$policy->isIdentifierDefinitionAllowedFor($this->registeredIdentifiers, $command->registeredIdentifier)) {
            throw new \DomainException(sprintf('Registered Identifier %s is not allowed.', $command->registeredIdentifier->type()->value));
        }

        $key = $command->registeredIdentifier->type()->value . ':' . $command->registeredIdentifier;
        if (array_any($this->registeredIdentifiers, fn($existing) => $key === $existing->type()->value . ':' . $existing)) {
            return [];
        }

        return [new RegisteredIdentifierAdded($this->partyId, $command->registeredIdentifier, $command->addedAt)];
    }

    protected function removeRegisteredIdentifier(RemoveRegisteredIdentifier $command): array
    {
        $key = $command->registeredIdentifier->type()->value . ':' . $command->registeredIdentifier;
        if (array_any($this->registeredIdentifiers, fn($existing) => $key === $existing->type()->value . ':' . $existing)) {
            return [new RegisteredIdentifierRemoved($this->partyId, $command->registeredIdentifier, $command->removedAt)];
        }

        return [];
    }

    protected function removeRole(RemoveRole $command): array
    {
        if (array_any($this->roles, fn($existingRole) => $existingRole->equals($command->role))) {
            return [new RoleRemoved($this->partyId, $command->role, $command->removedAt)];
        }

        return [];
    }

    /**
     * Roles and registered identifiers a party is registered with, checked against the policy and deduplicated.
     *
     * @param Role[] $roles
     * @param RegisteredIdentifier[] $registeredIdentifiers
     *
     * @return array{Role[], RegisteredIdentifier[]}
     */
    protected static function registration(array $roles, array $registeredIdentifiers, RegisteredIdentifierDefiningPolicy $policy): array
    {
        foreach ($registeredIdentifiers as $identifier) {
            if (!$policy->isIdentifierDefinitionAllowedFor([], $identifier)) {
                throw new \DomainException(sprintf('Registered Identifier %s is not allowed.', $identifier->type()->value));
            }
        }

        return [self::dedupeRoles($roles), self::dedupeIdentifiers($registeredIdentifiers)];
    }

    /**
     * @param Role[] $roles
     * @param RegisteredIdentifier[] $registeredIdentifiers
     */
    protected function applyRegistration(PartyId $partyId, array $roles, array $registeredIdentifiers): void
    {
        $this->partyId = $partyId;
        $this->roles = $roles;
        $this->registeredIdentifiers = $registeredIdentifiers;
    }

    /**
     * @param Role[] $roles
     *
     * @return Role[]
     */
    protected static function dedupeRoles(array $roles): array
    {
        $unique = [];
        foreach ($roles as $role) {
            $unique[(string) $role] = $role;
        }

        return array_values($unique);
    }

    /**
     * @param RegisteredIdentifier[] $identifiers
     *
     * @return RegisteredIdentifier[]
     */
    protected static function dedupeIdentifiers(array $identifiers): array
    {
        $unique = [];
        foreach ($identifiers as $identifier) {
            $key = $identifier->type()->value . ':' . $identifier;
            $unique[$key] = $identifier;
        }

        return array_values($unique);
    }
}
