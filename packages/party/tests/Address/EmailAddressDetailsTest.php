<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address;

use Assert\InvalidArgumentException;
use ByDomain\ArchIM\GlobalLocationNumber;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class EmailAddressDetailsTest extends TestCase
{
    #[Test]
    public function should_create_email_address_details_via_constructor(): void
    {
        // when
        $details = new EmailAddressDetails('john.doe@example.com');

        // then
        $this->assertSame('john.doe@example.com', $details->email);
    }

    #[Test]
    public function should_create_email_address_details_via_factory_method(): void
    {
        // when
        $details = EmailAddressDetails::of('john.doe@example.com');

        // then
        $this->assertSame('john.doe@example.com', $details->email);
    }

    #[Test]
    public function should_represent_itself_as_string(): void
    {
        // given
        $details = EmailAddressDetails::of('john.doe@example.com');

        // then
        $this->assertSame('john.doe@example.com', (string) $details);
    }

    #[Test]
    public function should_throw_exception_when_email_is_empty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Email address cannot be null or empty');

        new EmailAddressDetails('');
    }

    #[Test]
    public function should_throw_exception_when_email_has_no_at_sign(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid email address format: not-an-email');

        new EmailAddressDetails('not-an-email');
    }

    #[Test]
    public function should_throw_exception_when_email_domain_has_no_top_level_domain(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new EmailAddressDetails('john@localhost');
    }

    #[Test]
    public function should_be_equal_when_email_matches(): void
    {
        // given
        $a = EmailAddressDetails::of('john.doe@example.com');
        $b = EmailAddressDetails::of('john.doe@example.com');

        // expect
        $this->assertTrue($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_email_differs(): void
    {
        // given
        $a = EmailAddressDetails::of('john.doe@example.com');
        $b = EmailAddressDetails::of('jane.doe@example.com');

        // expect
        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_to_different_address_details_type(): void
    {
        // given
        $details = EmailAddressDetails::of('john.doe@example.com');
        $otherType = GLNAddressDetails::of(new GlobalLocationNumber('1234567890123'));

        // expect
        $this->assertFalse($details->equals($otherType));
    }
}
