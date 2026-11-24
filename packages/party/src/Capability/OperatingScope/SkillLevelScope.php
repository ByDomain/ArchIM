<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use Assert\Assertion;

final readonly class SkillLevelScope implements OperatingScope
{
    public function __construct(
        public string $level,
        public int $rank,
    ) {
        Assertion::notEmpty(trim($level), 'Skill level cannot be blank');
        Assertion::greaterThan($rank, 0, 'Rank must be positive');
    }

    public static function junior(): self
    {
        return new self('Junior', 1);
    }

    public static function mid(): self
    {
        return new self('Mid', 2);
    }

    public static function senior(): self
    {
        return new self('Senior', 3);
    }

    public static function expert(): self
    {
        return new self('Expert', 4);
    }

    public static function of(string $level, ?int $rank = null): self
    {
        if ($rank !== null) {
            return new self($level, $rank);
        }

        return match (strtolower($level)) {
            'junior' => self::junior(),
            'mid' => self::mid(),
            'senior' => self::senior(),
            'expert', 'advanced' => self::expert(),
            default => new self($level, 1),
        };
    }

    public function scopeType(): string
    {
        return 'SKILL_LEVEL';
    }

    public function satisfies(OperatingScope $requirement): bool
    {
        if (!$requirement instanceof self) {
            return false;
        }

        return $this->rank >= $requirement->rank;
    }

    public function equals(OperatingScope $other): bool
    {
        return $other instanceof self && $this->level === $other->level && $this->rank === $other->rank;
    }

    public function isAtLeast(SkillLevelScope $other): bool
    {
        return $this->rank >= $other->rank;
    }
}
