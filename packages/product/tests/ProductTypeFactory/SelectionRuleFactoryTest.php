<?php

declare(strict_types=1);

namespace ArchIM\Product\ProductTypeFactory;

use ArchIM\Product\Package\ProductSet;
use ArchIM\Product\UuidProductIdentifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SelectionRuleFactoryTest extends TestCase
{
    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function unknown_provider(): iterable
    {
        yield 'unknown set' => [['type' => 'isSubsetOf', 'set' => 'case', 'min' => 0, 'max' => 1], "Unknown product set 'case'"];
        yield 'unknown type' => [['type' => 'xor', 'rules' => []], "Unknown selection rule type 'xor'"];
    }

    /** @param array<string, mixed> $config */
    #[Test]
    #[DataProvider('unknown_provider')]
    public function a_rule_names_a_known_set_and_a_known_type(array $config, string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        new SelectionRuleFactory()->create($config, ['refill' => ProductSet::singleOf('refill', UuidProductIdentifier::random())]);
    }
}
