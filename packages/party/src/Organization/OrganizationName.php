<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Organization;

use ByDomain\ArchIM\Validity;

final readonly class OrganizationName
{
    public function __construct(
        public string $value,
        public OrganizationNameUse $use,
        public Validity $validity,
    ) {
        if ($value === '') {
            throw new \InvalidArgumentException('Organization name cannot be empty');
        }
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public static function of(string $value, OrganizationNameUse $use, ?Validity $validity = null): self
    {
        return new self($value, $use, $validity ?? Validity::always());
    }

    public function equals(mixed $other): bool
    {
        if (!$other instanceof self) {
            return false;
        }

        return $this->value === $other->value
            && $this->use === $other->use
            && $this->validity->equals($other->validity);
    }

    public function isValid(?\DateTimeImmutable $at = null): bool
    {
        return $at !== null ? $this->validity->isValidAt($at) : $this->validity->isCurrentlyValid();
    }

    public function expire(\DateTimeImmutable $at): self
    {
        return new self(
            $this->value,
            $this->use,
            new Validity($this->validity->validFrom, $at),
        );
    }
}
