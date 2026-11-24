<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Assert\Assertion;

final readonly class PartyInOrder
{
    /** @var list<RoleInOrder> */
    public array $roles;

    /** @param RoleInOrder[] $roles */
    public function __construct(
        public PartySnapshot $party,
        array $roles,
    ) {
        Assertion::notEmpty($roles, 'At least one role must be specified');
        Assertion::allIsInstanceOf($roles, RoleInOrder::class);

        $unique = [];
        foreach ($roles as $role) {
            $unique[$role->name] = $role;
        }
        $this->roles = array_values($unique);
    }

    public static function of(PartySnapshot $party, RoleInOrder ...$roles): self
    {
        return new self($party, $roles);
    }

    /** @param RoleInOrder[] $roles */
    public static function ofSet(PartySnapshot $party, array $roles): self
    {
        return new self($party, $roles);
    }

    /** @param array{partySnapshot: array<string, mixed>, roles: list<string>} $partyInOrder */
    public static function fromArray(array $partyInOrder): self
    {
        return new self(
            PartySnapshot::fromArray($partyInOrder['partySnapshot']),
            array_map(RoleInOrder::of(...), $partyInOrder['roles']),
        );
    }

    /** @return array{partySnapshot: array<string, mixed>, roles: list<string>} */
    public function toArray(): array
    {
        return [
            'partySnapshot' => $this->party->toArray(),
            'roles' => array_map(static fn(RoleInOrder $role): string => $role->name, $this->roles),
        ];
    }

    public function hasRole(RoleInOrder $role): bool
    {
        return array_any($this->roles, static fn(RoleInOrder $own): bool => $own->equals($role));
    }

    public function partyId(): string
    {
        return $this->party->partyId;
    }

    /** @return list<RoleInOrder> */
    public function roles(): array
    {
        return $this->roles;
    }

    public function party(): PartySnapshot
    {
        return $this->party;
    }
}
