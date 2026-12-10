<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability\OperatingScope;

use Assert\Assertion;

final readonly class TemporalScope implements OperatingScope
{
    public const int MONDAY = 1;
    public const int TUESDAY = 2;
    public const int WEDNESDAY = 3;
    public const int THURSDAY = 4;
    public const int FRIDAY = 5;
    public const int SATURDAY = 6;
    public const int SUNDAY = 7;

    public const array ALL_DAYS = [
        self::MONDAY,
        self::TUESDAY,
        self::WEDNESDAY,
        self::THURSDAY,
        self::FRIDAY,
        self::SATURDAY,
        self::SUNDAY,
    ];

    /** @var list<int> each day once, in the order first given: a set */
    public array $days;

    /** @param array<int> $days */
    public function __construct(
        array $days,
        public string $startTime,
        public string $endTime,
    ) {
        Assertion::notEmpty($days, 'Days cannot be empty');
        Assertion::allInteger($days, 'Days must all be integers');
        foreach ($days as $day) {
            Assertion::between($day, self::MONDAY, self::SUNDAY, 'Day must be between 1 (Monday) and 7 (Sunday)');
        }
        $this->days = array_values(array_unique($days));
    }

    public static function always(): self
    {
        return new self(self::ALL_DAYS, '00:00', '23:59:59');
    }

    public static function workingHours(): self
    {
        return self::workingDays('08:00', '18:00');
    }

    public static function workingDays(string $start, string $end): self
    {
        return new self([self::MONDAY, self::TUESDAY, self::WEDNESDAY, self::THURSDAY, self::FRIDAY], $start, $end);
    }

    public function scopeType(): string
    {
        return 'TEMPORAL';
    }

    public function satisfies(OperatingScope $requirement): bool
    {
        if (!$requirement instanceof self) {
            return false;
        }
        foreach ($requirement->days as $day) {
            if (!in_array($day, $this->days, true)) {
                return false;
            }
        }

        return $this->startTime <= $requirement->startTime && $this->endTime >= $requirement->endTime;
    }

    public function equals(OperatingScope $other): bool
    {
        return $other instanceof self && SetOf::same($this->days, $other->days) && $this->startTime === $other->startTime && $this->endTime === $other->endTime;
    }

    public function isAvailable(int $dayOfWeek, string $time): bool
    {
        return in_array($dayOfWeek, $this->days, true) && $time >= $this->startTime && $time <= $this->endTime;
    }
}
