<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability;

use Assert\Assertion;
use ByDomain\ArchIM\Party\Capability\OperatingScope\OperatingScope;
use ByDomain\ArchIM\Party\PublishedLanguage\CapabilityId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Validity;

final readonly class Capability
{
    /** @param OperatingScope[] $scopes */
    private function __construct(
        public CapabilityId $id,
        public PartyId $partyId,
        public CapabilityType $type,
        public array $scopes,
        public Validity $validity,
    ) {
        Assertion::allIsInstanceOf($scopes, OperatingScope::class, 'scopes elements should be instance of ' . OperatingScope::class);
    }

    public static function forParty(PartyId $partyId): CapabilityBuilder
    {
        return new CapabilityBuilder($partyId);
    }

    public function isCurrentlyValid(): bool
    {
        return $this->validity->isCurrentlyValid();
    }

    public function isValidAt(\DateTimeImmutable $instant): bool
    {
        return $this->validity->isValidAt($instant);
    }

    /**
     * @param class-string<OperatingScope> $scopeClass
     */
    public function scope(string $scopeClass): ?OperatingScope
    {
        return array_find($this->scopes, fn($scope) => $scope instanceof $scopeClass);
    }

    /**
     * @param class-string<OperatingScope> $scopeClass
     */
    public function hasScope(string $scopeClass): bool
    {
        return $this->scope($scopeClass) !== null;
    }

    public function satisfies(CapabilityRequirement $requirement): bool
    {
        if (!$this->isCurrentlyValid()) {
            return false;
        }
        if (!$this->type->equals($requirement->requiredType)) {
            return false;
        }

        return $this->satisfiesScopeRequirements($requirement->scopeRequirements);
    }

    public function satisfiesAt(CapabilityRequirement $requirement, \DateTimeImmutable $at): bool
    {
        if (!$this->isValidAt($at)) {
            return false;
        }
        if (!$this->type->equals($requirement->requiredType)) {
            return false;
        }

        return $this->satisfiesScopeRequirements($requirement->scopeRequirements);
    }

    public function equals(mixed $other): bool
    {
        if (!$other instanceof self) {
            return false;
        }

        return $this->id->equals($other->id);
    }

    public function hasSameContentAs(self $other): bool
    {
        if (!$this->hasSameTypeAndScope($other)) {
            return false;
        }

        if (!$this->validity->equals($other->validity)) {
            return false;
        }

        return true;
    }

    public function hasSameTypeAndScope(self $other): bool
    {
        if (!$this->type->equals($other->type)) {
            return false;
        }

        if (count($this->scopes) !== count($other->scopes)) {
            return false;
        }

        if (array_any($this->scopes, fn($myScope) => !$this->scopesContain($other->scopes, $myScope))) {
            return false;
        }

        return true;
    }

    public function invalidateAt(\DateTimeImmutable $validTo): self
    {
        return new self(
            $this->id,
            $this->partyId,
            $this->type,
            $this->scopes,
            Validity::between($this->validity->validFrom, $validTo),
        );
    }

    /** @param OperatingScope[] $scopes */
    public static function create(CapabilityId $id, PartyId $partyId, CapabilityType $type, array $scopes, Validity $validity): self
    {
        return new self($id, $partyId, $type, $scopes, $validity);
    }

    /**
     * @param OperatingScope[] $haystack
     */
    private function scopesContain(array $haystack, OperatingScope $needle): bool
    {
        return array_any($haystack, fn(OperatingScope $candidate): bool => $candidate->equals($needle));
    }

    /** @param ScopeRequirement[] $scopeRequirements */
    private function satisfiesScopeRequirements(array $scopeRequirements): bool
    {
        return array_all($scopeRequirements, fn($scopeReq) => $this->satisfiesScopeRequirement($scopeReq));
    }

    private function satisfiesScopeRequirement(ScopeRequirement $requirement): bool
    {
        return array_any($this->scopes, fn($scope) => $requirement->scopeType === $scope->scopeType() && $scope->satisfies($requirement->requiredScope));
    }
}
