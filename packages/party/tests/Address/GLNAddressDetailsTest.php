<?php

declare(strict_types=1);

namespace ArchIM\Party\Address;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class GLNAddressDetailsTest extends TestCase
{
    #[Test]
    public function should_create_gln_address_details_via_constructor(): void
    {
        // given
        $gln = '1234567890123';

        // when
        $details = new GLNAddressDetails($gln);

        // then
        $this->assertSame($gln, $details->gln);
    }

    #[Test]
    public function should_create_gln_address_details_via_factory_method(): void
    {
        // given
        $gln = '1234567890123';

        // when
        $details = GLNAddressDetails::of($gln);

        // then
        $this->assertSame($gln, $details->gln);
    }

    #[Test]
    public function should_represent_itself_as_string(): void
    {
        // given
        $details = GLNAddressDetails::of('1234567890123');

        // then
        $this->assertSame('1234567890123', (string) $details);
    }

    #[Test]
    public function should_be_equal_when_gln_matches(): void
    {
        // given
        $a = GLNAddressDetails::of('1234567890123');
        $b = GLNAddressDetails::of('1234567890123');

        // expect
        $this->assertTrue($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_gln_differs(): void
    {
        // given
        $a = GLNAddressDetails::of('1234567890123');
        $b = GLNAddressDetails::of('9876543210123');

        // expect
        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_to_different_address_details_type(): void
    {
        // given
        $details = GLNAddressDetails::of('1234567890123');
        $otherType = EmailAddressDetails::of('john.doe@example.com');

        // expect
        $this->assertFalse($details->equals($otherType));
    }

    #[Test]
    public function should_not_allow_gln_with_invalid_length(): void
    {
        $this->expectException(InvalidArgumentException::class);

        GLNAddressDetails::of('111');
    }

    #[Test]
    public function should_not_allow_gln_with_non_digit_characters(): void
    {
        $this->expectException(InvalidArgumentException::class);

        GLNAddressDetails::of('123456789012z');
    }
}
