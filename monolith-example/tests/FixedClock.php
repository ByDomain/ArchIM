<?php

declare(strict_types=1);

namespace ArchIM\MonolithExample;

use Ecotone\Messaging\Scheduling\Duration;
use Ecotone\Messaging\Scheduling\SleepInterface;
use Psr\Clock\ClockInterface;

/**
 * The kernel's clock in the scenarios. It stands at `NOW` until the kernel's processes first run, and moves only
 * while they run (`whileProcessesRun()`), as time passes for them: a run of a consumer ends once its time limit passed
 * on this clock, and a wait between two polls is counted without being waited. A request is carried out at the moment
 * the clock stands at.
 */
final class FixedClock implements ClockInterface, SleepInterface
{
    public const string NOW = '2026-12-01T10:00:00.000000+00:00';

    private int $passedMicroseconds = 0;

    private ?int $runningSince = null;

    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::NOW)->modify(\sprintf('+%d microseconds', $this->passed()));
    }

    public function sleep(Duration $duration): void
    {
        $this->passedMicroseconds += max(0, $duration->inMicroseconds());
    }

    /**
     * @template T
     *
     * @param callable(): T $processes
     *
     * @return T
     */
    public function whileProcessesRun(callable $processes): mixed
    {
        $this->runningSince = hrtime(true);
        try {
            return $processes();
        } finally {
            $this->passedMicroseconds = $this->passed();
            $this->runningSince = null;
        }
    }

    private function passed(): int
    {
        return $this->passedMicroseconds + ($this->runningSince === null ? 0 : intdiv(hrtime(true) - $this->runningSince, 1000));
    }
}
