<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Person;

final readonly class PersonalData
{
    private const string EMPTY = '';

    public function __construct(
        public string $firstName,
        public string $lastName,
    ) {}

    public static function from(?string $firstName, ?string $lastName): self
    {
        return new self($firstName ?? self::EMPTY, $lastName ?? self::EMPTY);
    }

    public static function empty(): self
    {
        return new self(self::EMPTY, self::EMPTY);
    }

    public function firstName(): string
    {
        return $this->firstName;
    }

    public function lastName(): string
    {
        return $this->lastName;
    }

    public function equals(self $other): bool
    {
        return $this->firstName === $other->firstName && $this->lastName === $other->lastName;
    }
}
