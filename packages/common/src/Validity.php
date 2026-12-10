<?php

declare(strict_types=1);

namespace ArchIM;

use Assert\Assertion;

final class Validity
{
    public static ?Validity $always = null;

    public function __construct(
        public readonly \DateTimeImmutable $validFrom,
        public readonly \DateTimeImmutable $validTo,
    ) {
        Assertion::greaterOrEqualThan($validTo, $validFrom, 'Validity.validTo must be greater than or equal to validFrom');
    }

    public static function always(): self
    {
        return self::getAlways();
    }

    public static function until(\DateTimeImmutable $validTo): self
    {
        return new self(new \DateTimeImmutable('@0'), $validTo);
    }

    public static function from(\DateTimeImmutable $validFrom): self
    {
        return new self($validFrom, new \DateTimeImmutable('@' . PHP_INT_MAX));
    }

    public static function between(?\DateTimeImmutable $validFrom, ?\DateTimeImmutable $validTo): self
    {
        if ($validFrom === null && $validTo === null) {
            return self::always();
        }
        if ($validFrom === null) {
            return self::until($validTo);
        }
        if ($validTo === null) {
            return self::from($validFrom);
        }

        return new self($validFrom, $validTo);
    }

    public static function fromArray(array $value): self
    {
        return self::between(
            new \DateTimeImmutable()->setTimestamp($value['validFrom']),
            new \DateTimeImmutable()->setTimestamp($value['validTo']),
        );
    }

    public function isValidAt(\DateTimeImmutable $instant): bool
    {
        return $instant >= $this->validFrom && $instant <= $this->validTo;
    }

    public function hasExpired(\DateTimeImmutable $instant): bool
    {
        return $instant > $this->validTo;
    }

    public function isCurrentlyValid(): bool
    {
        return $this->isValidAt(new \DateTimeImmutable());
    }

    /** Whether both are valid at some instant; both ends are inclusive, so periods touching at an instant overlap. */
    public function overlaps(Validity $other): bool
    {
        return $this->validFrom <= $other->validTo && $other->validFrom <= $this->validTo;
    }

    public function contains(Validity $other): bool
    {
        return $this->validFrom <= $other->validFrom && $this->validTo >= $other->validTo;
    }

    public function equals(mixed $other): bool
    {
        if (!$other instanceof self) {
            return false;
        }

        return $this->validFrom == $other->validFrom && $this->validTo == $other->validTo;
    }

    private static function getAlways(): self
    {
        if (self::$always === null) {
            self::$always = new self(new \DateTimeImmutable('@0'), new \DateTimeImmutable('@' . PHP_INT_MAX));
        }

        return self::$always;
    }

    public function toArray(): array
    {
        return [
            'validFrom' => $this->validFrom->getTimestamp(),
            'validTo' => $this->validTo->getTimestamp(),
        ];
    }

}
