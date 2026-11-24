<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address;

use ByDomain\ArchIM\GlobalLocationNumber;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class GLNAddressDetailsTest extends TestCase
{
    #[Test]
    public function should_create_gln_address_details_via_constructor(): void
    {
        // given
        $gln = new GlobalLocationNumber('1234567890123');

        // when
        $details = new GLNAddressDetails($gln);

        // then
        $this->assertSame($gln, $details->gln);
    }

    #[Test]
    public function should_create_gln_address_details_via_factory_method(): void
    {
        // given
        $gln = new GlobalLocationNumber('1234567890123');

        // when
        $details = GLNAddressDetails::of($gln);

        // then
        $this->assertSame($gln, $details->gln);
    }

    #[Test]
    public function should_represent_itself_as_string(): void
    {
        // given
        $details = GLNAddressDetails::of(new GlobalLocationNumber('1234567890123'));

        // then
        $this->assertSame('1234567890123', (string) $details);
    }

    #[Test]
    public function should_be_equal_when_gln_matches(): void
    {
        // given
        $a = GLNAddressDetails::of(new GlobalLocationNumber('1234567890123'));
        $b = GLNAddressDetails::of(new GlobalLocationNumber('1234567890123'));

        // expect
        $this->assertTrue($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_gln_differs(): void
    {
        // given
        $a = GLNAddressDetails::of(new GlobalLocationNumber('1234567890123'));
        $b = GLNAddressDetails::of(new GlobalLocationNumber('9876543210123'));

        // expect
        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_to_different_address_details_type(): void
    {
        // given
        $details = GLNAddressDetails::of(new GlobalLocationNumber('1234567890123'));
        $otherType = EmailAddressDetails::of('john.doe@example.com');

        // expect
        $this->assertFalse($details->equals($otherType));
    }
}
