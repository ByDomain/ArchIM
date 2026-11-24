<?php

declare(strict_types=1);

namespace ByDomain\ArchIM;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class GlobalLocationNumberTest extends TestCase
{
    #[Test]
    public function should_create_valid_gln(): void
    {
        self::assertSame($locationNumber = '1234567890123', (new GlobalLocationNumber($locationNumber))->gln);
    }

    #[Test]
    public function should_not_allow_gln_with_invalid_length(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GlobalLocationNumber('111');
    }

    #[Test]
    public function should_not_allow_gln_with_invalid_non_digit_characters(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GlobalLocationNumber('123456789012z');
    }
}
