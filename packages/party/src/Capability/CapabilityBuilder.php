<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability;

use ArchIM\Party\Capability\OperatingScope\OperatingScope;
use ArchIM\Party\PublishedLanguage\CapabilityId;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Validity;

final class CapabilityBuilder
{
    private ?CapabilityId $capabilityId = null;

    private ?CapabilityType $type = null;

    /** @var OperatingScope[] */
    private array $scopes = [];

    private ?Validity $validity = null;

    public function __construct(private readonly PartyId $partyId) {}

    public function type(CapabilityType|string $type): self
    {
        $this->type = is_string($type) ? CapabilityType::of($type) : $type;

        return $this;
    }

    public function withCapabilityId(CapabilityId $capabilityId): self
    {
        $this->capabilityId = $capabilityId;

        return $this;
    }

    public function withScope(OperatingScope $scope): self
    {
        $this->scopes[] = $scope;

        return $this;
    }

    public function validUntil(\DateTimeImmutable $validTo): self
    {
        $this->validity = Validity::until($validTo);

        return $this;
    }

    public function validFrom(\DateTimeImmutable $validFrom): self
    {
        $this->validity = Validity::from($validFrom);

        return $this;
    }

    public function validBetween(\DateTimeImmutable $validFrom, \DateTimeImmutable $validTo): self
    {
        $this->validity = Validity::between($validFrom, $validTo);

        return $this;
    }

    public function validity(Validity $validity): self
    {
        $this->validity = $validity;

        return $this;
    }

    public function build(): Capability
    {
        if ($this->type === null) {
            throw new \InvalidArgumentException('Capability type is required');
        }

        return Capability::create(
            $this->capabilityId ?? CapabilityId::random(),
            $this->partyId,
            $this->type,
            $this->scopes,
            $this->validity ?? Validity::always(),
        );
    }
}
