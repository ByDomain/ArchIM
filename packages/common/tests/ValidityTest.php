<?php

declare(strict_types=1);

namespace ArchIM;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ValidityTest extends TestCase
{
    #[Test]
    public function should_create_always_valid_period(): void
    {
        // when
        $validity = Validity::always();

        // then
        $this->assertTrue($validity->isValidAt(new \DateTimeImmutable('@0')));
        $this->assertTrue($validity->isValidAt(new \DateTimeImmutable()));
        $this->assertFalse($validity->hasExpired(new \DateTimeImmutable()));
    }

    #[Test]
    public function should_create_validity_from_specific_instant(): void
    {
        // given
        $from = new \DateTimeImmutable('2025-01-01T00:00:00Z');

        // when
        $validity = Validity::from($from);

        // then
        $this->assertFalse($validity->isValidAt(new \DateTimeImmutable('2024-12-31T23:59:59Z')));
        $this->assertTrue($validity->isValidAt(new \DateTimeImmutable('2025-01-01T00:00:00Z')));
        $this->assertTrue($validity->isValidAt(new \DateTimeImmutable('2030-01-01T00:00:00Z')));
    }

    #[Test]
    public function should_create_validity_until_specific_instant(): void
    {
        // given
        $until = new \DateTimeImmutable('2030-12-31T23:59:59Z');

        // when
        $validity = Validity::until($until);

        // then
        $this->assertTrue($validity->isValidAt(new \DateTimeImmutable('@0')));
        $this->assertTrue($validity->isValidAt(new \DateTimeImmutable('2025-06-15T12:00:00Z')));
        // validTo is inclusive
        $this->assertTrue($validity->isValidAt(new \DateTimeImmutable('2030-12-31T23:59:59Z')));
    }

    #[Test]
    public function should_create_validity_between_two_instants(): void
    {
        // given
        $from = new \DateTimeImmutable('2020-01-01T00:00:00Z');
        $to = new \DateTimeImmutable('2030-01-01T00:00:00Z');

        // when
        $validity = Validity::between($from, $to);

        // then
        $this->assertFalse($validity->isValidAt(new \DateTimeImmutable('2019-12-31T23:59:59Z')));
        // validFrom is inclusive
        $this->assertTrue($validity->isValidAt(new \DateTimeImmutable('2020-01-01T00:00:00Z')));
        $this->assertTrue($validity->isValidAt(new \DateTimeImmutable('2025-06-15T12:00:00Z')));
        // validTo is inclusive
        $this->assertTrue($validity->isValidAt(new \DateTimeImmutable('2030-01-01T00:00:00Z')));
    }

    #[Test]
    public function should_check_if_validity_has_expired(): void
    {
        // given
        $expired = Validity::until(new \DateTimeImmutable('-1 day'));
        $notExpired = Validity::until(new \DateTimeImmutable('+1 day'));

        // expect
        $this->assertTrue($expired->hasExpired(new \DateTimeImmutable()));
        $this->assertFalse($notExpired->hasExpired(new \DateTimeImmutable()));
    }

    #[Test]
    public function should_handle_null_instants_in_between_method(): void
    {
        // when
        $always = Validity::between(null, null);
        $from = Validity::between(new \DateTimeImmutable('2020-01-01T00:00:00Z'), null);
        $until = Validity::between(null, new \DateTimeImmutable('2030-01-01T00:00:00Z'));

        // then
        $this->assertEquals(Validity::always(), $always);
        $this->assertTrue($from->isValidAt(new \DateTimeImmutable('2025-06-15T12:00:00Z')));
        $this->assertTrue($until->isValidAt(new \DateTimeImmutable('2025-06-15T12:00:00Z')));
    }

    #[Test]
    public function should_detect_overlapping_validity_periods(): void
    {
        // given
        $first = Validity::between(
            new \DateTimeImmutable('2020-01-01T00:00:00Z'),
            new \DateTimeImmutable('2025-01-01T00:00:00Z'),
        );
        $overlapping = Validity::between(
            new \DateTimeImmutable('2024-01-01T00:00:00Z'),
            new \DateTimeImmutable('2030-01-01T00:00:00Z'),
        );

        // expect
        $this->assertTrue($first->overlaps($overlapping));
        $this->assertTrue($overlapping->overlaps($first));
    }

    #[Test]
    public function should_detect_non_overlapping_validity_periods(): void
    {
        // given
        $first = Validity::between(
            new \DateTimeImmutable('2020-01-01T00:00:00Z'),
            new \DateTimeImmutable('2023-01-01T00:00:00Z'),
        );
        $second = Validity::between(
            new \DateTimeImmutable('2025-01-01T00:00:00Z'),
            new \DateTimeImmutable('2030-01-01T00:00:00Z'),
        );

        // expect
        $this->assertFalse($first->overlaps($second));
        $this->assertFalse($second->overlaps($first));
    }

    #[Test]
    public function should_overlap_when_periods_touch_at_an_instant(): void
    {
        // given — validTo of first equals validFrom of second; both ends are inclusive, so both are valid at it
        $boundary = new \DateTimeImmutable('2025-01-01T00:00:00Z');
        $first = Validity::until($boundary);
        $second = Validity::from($boundary);

        // expect
        $this->assertTrue($first->overlaps($second));
        $this->assertTrue($second->overlaps($first));
        $this->assertTrue($first->isValidAt($boundary) && $second->isValidAt($boundary));
    }

    #[Test]
    public function should_not_overlap_when_one_ends_an_instant_before_the_other_starts(): void
    {
        // given
        $first = Validity::until(new \DateTimeImmutable('2024-12-31T23:59:59.999999Z'));
        $second = Validity::from(new \DateTimeImmutable('2025-01-01T00:00:00Z'));

        // expect
        $this->assertFalse($first->overlaps($second));
        $this->assertFalse($second->overlaps($first));
    }

    #[Test]
    public function should_be_equal_when_both_periods_have_same_boundaries(): void
    {
        // given
        $from = new \DateTimeImmutable('2020-01-01T00:00:00Z');
        $to = new \DateTimeImmutable('2030-01-01T00:00:00Z');

        // expect
        $this->assertTrue(Validity::between($from, $to)->equals(Validity::between($from, $to)));
        $this->assertTrue(Validity::always()->equals(Validity::always()));
    }

    #[Test]
    public function should_not_be_equal_when_periods_have_different_boundaries(): void
    {
        // given
        $first = Validity::between(
            new \DateTimeImmutable('2020-01-01T00:00:00Z'),
            new \DateTimeImmutable('2030-01-01T00:00:00Z'),
        );
        $second = Validity::between(
            new \DateTimeImmutable('2021-01-01T00:00:00Z'),
            new \DateTimeImmutable('2030-01-01T00:00:00Z'),
        );

        // expect
        $this->assertFalse($first->equals($second));
    }

    #[Test]
    public function should_not_be_equal_to_non_validity_value(): void
    {
        // expect
        $this->assertFalse(Validity::always()->equals(null));
        $this->assertFalse(Validity::always()->equals('always'));
    }

    #[Test]
    public function should_reject_validity_with_valid_to_before_valid_from(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Validity.validTo must be greater than or equal to validFrom');

        new Validity(
            new \DateTimeImmutable('2026-01-01T00:00:00Z'),
            new \DateTimeImmutable('2025-01-01T00:00:00Z'),
        );
    }

    #[Test]
    public function should_detect_containing_validity_periods(): void
    {
        $validity = new Validity(
            $start = new \DateTimeImmutable('2025-01-01T00:00:00Z'),
            $end = new \DateTimeImmutable('2026-01-01T00:00:00Z'),
        );

        self::assertTrue($validity->contains($validity));
        self::assertTrue($validity->contains(Validity::between(new \DateTimeImmutable('2025-01-02T00:00:00Z'), new \DateTimeImmutable('2025-12-31T00:00:00Z'))));
        self::assertTrue($validity->contains(Validity::between(new \DateTimeImmutable('2025-01-01T00:00:01Z'), new \DateTimeImmutable('2025-12-31T23:59:59Z'))));
        self::assertFalse($validity->contains(Validity::from($end)));
        self::assertFalse($validity->contains(Validity::until($start)));
    }

    #[Test]
    public function a_period_open_at_one_end_is_bounded_at_the_other(): void
    {
        $from = Validity::between(new \DateTimeImmutable('2020-01-01T00:00:00Z'), null);
        $until = Validity::between(null, new \DateTimeImmutable('2030-01-01T00:00:00Z'));

        self::assertFalse($from->isValidAt(new \DateTimeImmutable('2019-12-31T23:59:59Z')));
        self::assertFalse($until->isValidAt(new \DateTimeImmutable('2030-01-01T00:00:01Z')));
    }

    #[Test]
    public function a_period_has_not_expired_at_its_last_instant(): void
    {
        $end = new \DateTimeImmutable('2030-01-01T00:00:00Z');

        self::assertFalse(Validity::until($end)->hasExpired($end));
        self::assertTrue(Validity::until($end)->hasExpired($end->modify('+1 second')));
    }
}
