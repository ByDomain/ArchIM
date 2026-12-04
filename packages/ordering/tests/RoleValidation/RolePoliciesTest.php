<?php

declare(strict_types=1);

namespace ArchIM\Ordering\RoleValidation;

use ArchIM\Ordering\PublishedLanguage\PartyInOrder;
use ArchIM\Ordering\PublishedLanguage\PartySnapshot;
use ArchIM\Ordering\PublishedLanguage\RoleInOrder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RolePoliciesTest extends TestCase
{
    #[Test]
    public function an_order_has_one_orderer_one_executor_and_at_most_one_payer(): void
    {
        $policy = new OrderLevelRolePolicy();

        $policy->validate([self::party(RoleInOrder::ORDERER, RoleInOrder::PAYER), self::party(RoleInOrder::EXECUTOR)]);
        $policy->validate([self::party(RoleInOrder::ORDERER), self::party(RoleInOrder::EXECUTOR)]);
        $this->addToAssertionCount(2);
    }

    /** @return iterable<string, array{list<PartyInOrder>, string}> */
    public static function refused_at_order_level_provider(): iterable
    {
        yield 'no orderer' => [[self::party(RoleInOrder::EXECUTOR)], 'ORDERER role must appear exactly once, found: 0'];
        yield 'two orderers' => [[self::party(RoleInOrder::ORDERER), self::party(RoleInOrder::ORDERER, RoleInOrder::EXECUTOR)], 'ORDERER role must appear exactly once, found: 2'];
        yield 'no executor' => [[self::party(RoleInOrder::ORDERER)], 'EXECUTOR role must appear exactly once, found: 0'];
        yield 'two executors' => [[self::party(RoleInOrder::ORDERER, RoleInOrder::EXECUTOR), self::party(RoleInOrder::EXECUTOR)], 'EXECUTOR role must appear exactly once, found: 2'];
        yield 'two payers' => [[self::party(RoleInOrder::ORDERER, RoleInOrder::PAYER), self::party(RoleInOrder::EXECUTOR, RoleInOrder::PAYER)], 'PAYER role can appear at most once, found: 2'];
        yield 'a delivery contact' => [[self::party(RoleInOrder::ORDERER), self::party(RoleInOrder::EXECUTOR, RoleInOrder::DELIVERY_CONTACT)], 'DELIVERY_CONTACT role is only allowed at order line level, found: 1'];
        yield 'a person authorised to pick up' => [[self::party(RoleInOrder::ORDERER), self::party(RoleInOrder::EXECUTOR), self::party(RoleInOrder::PICKUP_AUTHORIZED)], 'PICKUP_AUTHORIZED role is only allowed at order line level, found: 1'];
    }

    /** @param list<PartyInOrder> $parties */
    #[Test]
    #[DataProvider('refused_at_order_level_provider')]
    public function an_order_without_its_roles_or_with_line_roles_is_refused(array $parties, string $reason): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage($reason);

        new OrderLevelRolePolicy()->validate($parties);
    }

    #[Test]
    public function a_line_may_have_its_own_roles_or_none(): void
    {
        $policy = new OrderLineLevelRolePolicy();

        $policy->validate([self::party(RoleInOrder::DELIVERY_CONTACT), self::party(RoleInOrder::PICKUP_AUTHORIZED)]);
        $policy->validate([]);
        $this->addToAssertionCount(2);
    }

    /** @return iterable<string, array{list<PartyInOrder>, string}> */
    public static function refused_at_line_level_provider(): iterable
    {
        yield 'an orderer' => [[self::party(RoleInOrder::ORDERER)], 'ORDERER role is only allowed at order level, found: 1 at line level'];
        yield 'an executor' => [[self::party(RoleInOrder::EXECUTOR)], 'EXECUTOR role is only allowed at order level, found: 1 at line level'];
        yield 'two payers' => [[self::party(RoleInOrder::PAYER), self::party(RoleInOrder::PAYER)], 'PAYER role is only allowed at order level, found: 2 at line level'];
    }

    /** @param list<PartyInOrder> $parties */
    #[Test]
    #[DataProvider('refused_at_line_level_provider')]
    public function a_line_has_none_of_the_roles_of_the_order(array $parties, string $reason): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage($reason);

        new OrderLineLevelRolePolicy()->validate($parties);
    }

    #[Test]
    public function a_process_uses_its_own_policies_and_any_other_allows_every_role(): void
    {
        $order = new OrderLevelRolePolicy();
        $line = new OrderLineLevelRolePolicy();
        $locator = new RoleValidationPolicyLocator(['service-visit' => $order], ['service-visit' => $line]);

        self::assertSame($order, $locator->forOrderLevel('service-visit'));
        self::assertSame($line, $locator->forOrderLineLevel('service-visit'));
        self::assertInstanceOf(AlwaysValidRolePolicy::class, $locator->forOrderLevel('delivery'));
        self::assertInstanceOf(AlwaysValidRolePolicy::class, $locator->forOrderLineLevel('delivery'));
    }

    private static function party(string ...$roles): PartyInOrder
    {
        static $number = 0;

        return PartyInOrder::of(PartySnapshot::of(\sprintf('00000000-0000-4000-8000-%012d', ++$number), 'Party ' . $number), ...array_map(RoleInOrder::of(...), $roles));
    }
}
