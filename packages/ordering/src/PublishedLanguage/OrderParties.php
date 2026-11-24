<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Assert\Assertion;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Fulfillment\RoleValidationPolicy;

final readonly class OrderParties
{
    /** @var list<PartyInOrder> */
    private array $parties;

    /** @param PartyInOrder[] $parties */
    private function __construct(array $parties)
    {
        $this->parties = array_values($parties);
    }

    /** @param PartyInOrder[] $parties */
    public static function of(array $parties, RoleValidationPolicy $policy): self
    {
        Assertion::allIsInstanceOf($parties, PartyInOrder::class);

        $policy->validate(array_values($parties));

        return new self($parties);
    }

    public static function empty(): self
    {
        return new self([]);
    }

    /** Parties the order validated when they were given to it (the parties of a line). */
    public static function validated(PartyInOrder ...$parties): self
    {
        return new self($parties);
    }

    /**
     * Parties read back from the order's own storage, validated when the order was created.
     *
     * @param list<array{partySnapshot: array<string, mixed>, roles: list<string>}> $array
     */
    public static function fromArray(array $array): self
    {
        return new self(array_map(PartyInOrder::fromArray(...), $array));
    }

    /** @return list<array{partySnapshot: array<string, mixed>, roles: list<string>}> */
    public function toArray(): array
    {
        return array_map(static fn(PartyInOrder $party): array => $party->toArray(), $this->parties);
    }

    /** @return list<PartyInOrder> */
    public function parties(): array
    {
        return $this->parties;
    }

    /** @return list<PartyInOrder> */
    public function partiesWithRole(RoleInOrder $role): array
    {
        return array_values(array_filter($this->parties, static fn(PartyInOrder $party): bool => $party->hasRole($role)));
    }

    public function partyWithRole(RoleInOrder $role): PartyInOrder
    {
        $found = $this->partiesWithRole($role);
        if ($found === []) {
            throw new \LogicException("No party found with role: {$role}");
        }
        if (\count($found) > 1) {
            throw new \LogicException("Expected exactly one party with role {$role}, found: " . \count($found));
        }

        return $found[0];
    }

    /** Parties of `$right` take over the roles they play; parties of `$left` keep only their other roles. */
    public static function merge(self $left, self $right): self
    {
        $rightRoles = [];
        foreach ($right->parties as $party) {
            foreach ($party->roles() as $role) {
                $rightRoles[$role->name] = true;
            }
        }

        $kept = [];
        foreach ($left->parties as $party) {
            $remaining = array_values(array_filter($party->roles(), static fn(RoleInOrder $role): bool => !isset($rightRoles[$role->name])));
            if ($remaining !== []) {
                $kept[] = PartyInOrder::ofSet($party->party(), $remaining);
            }
        }

        return new self([...$kept, ...$right->parties]);
    }

    public function isEmpty(): bool
    {
        return $this->parties === [];
    }
}
