<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Crm;

use ArchIM\DemoApp\Crm\LocalMoment;
use ArchIM\DemoApp\Crm\NotAMoment;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LocalMomentTest extends TestCase
{
    #[Test]
    public function a_moment_is_shown_in_the_demo_s_time_zone_to_the_minute(): void
    {
        self::assertSame('2026-12-17T11:30', LocalMoment::shown(new \DateTimeImmutable('2026-12-17T10:30:45+00:00'), 'Europe/Warsaw'));
    }

    #[Test]
    public function a_moment_given_in_the_demo_s_time_zone_is_sent_in_utc(): void
    {
        self::assertSame('2026-12-17T10:30:00.000000+00:00', LocalMoment::inUtc('2026-12-17T11:30', 'Europe/Warsaw'));
        self::assertSame('2026-07-01T08:00:00.000000+00:00', LocalMoment::inUtc('2026-07-01T10:00', 'Europe/Warsaw'), 'in summer time');
        self::assertSame('2026-12-17T11:30:00.000000+00:00', LocalMoment::inUtc('2026-12-17T11:30', 'UTC'));
    }

    #[Test]
    public function a_value_not_of_the_form_is_no_moment(): void
    {
        foreach (['yesterday', '2026-13-01T10:00', '2026-12-17 10:30', '2026-12-17T10:30:00', ''] as $value) {
            try {
                LocalMoment::inUtc($value, 'Europe/Warsaw');
                self::fail(\sprintf('"%s" is taken as a moment', $value));
            } catch (NotAMoment $notAMoment) {
                self::assertSame($value, $notAMoment->value);
            }
        }
        self::assertSame('Nothing is not a moment in UTC.', new NotAMoment('', 'UTC')->getMessage());
    }

    #[Test]
    public function a_local_time_the_clocks_skip_is_no_moment(): void
    {
        $this->expectExceptionObject(new NotAMoment('2026-03-29T02:30', 'Europe/Warsaw'));
        $this->expectExceptionMessage('"2026-03-29T02:30" is not a moment in Europe/Warsaw.');

        LocalMoment::inUtc('2026-03-29T02:30', 'Europe/Warsaw');
    }

    #[Test]
    public function a_local_time_the_clocks_go_through_twice_is_the_second_of_the_two(): void
    {
        self::assertSame('2026-10-25T01:30:00.000000+00:00', LocalMoment::inUtc('2026-10-25T02:30', 'Europe/Warsaw'));
        self::assertSame('2026-03-29T01:30:00.000000+00:00', LocalMoment::inUtc('2026-03-29T03:30', 'Europe/Warsaw'), 'just after the gap');
    }
}
