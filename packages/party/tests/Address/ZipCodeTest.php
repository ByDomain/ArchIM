<?php

declare(strict_types=1);

namespace ArchIM\Party\Address;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ZipCodeTest extends TestCase
{
    #[Test]
    public function two_zip_codes_are_equal_when_they_have_the_same_value(): void
    {
        $this->assertTrue(ZipCode::of('12-345')->equals(new ZipCode('12-345')));
    }

    #[Test]
    public function two_zip_codes_are_not_equal_when_they_have_different_values(): void
    {
        $this->assertFalse(ZipCode::of('12-345')->equals(ZipCode::of('99-999')));
    }

    #[Test]
    public function is_not_equal_to_non_zip_code_value(): void
    {
        $this->assertFalse(ZipCode::of('12-345')->equals('12-345'));
    }

    #[Test]
    public function is_not_equal_to_null(): void
    {
        $this->assertFalse(ZipCode::of('12-345')->equals(null));
    }
}
