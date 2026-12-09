<?php

declare(strict_types=1);

namespace ArchIM\Testing\Kernel;

/**
 * The exception handlers a test found, restored after it: a booted Symfony kernel registers its own (FrameworkBundle
 * on Symfony 7.4), and PHPUnit marks a test that leaves one behind as risky.
 */
final readonly class ExceptionHandlers
{
    private function __construct(private mixed $current) {}

    public static function snapshot(): self
    {
        return new self(self::current());
    }

    public function restore(): void
    {
        for ($left = 100; self::current() !== $this->current && $left > 0; --$left) {
            restore_exception_handler();
        }
    }

    private static function current(): mixed
    {
        $current = set_exception_handler(null);
        restore_exception_handler();

        return $current;
    }
}
