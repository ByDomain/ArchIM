<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\User;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CallerTest extends TestCase
{
    #[Test]
    public function a_permission_held_everywhere_holds_with_or_without_a_resource(): void
    {
        $caller = self::caller(true, new HeldPermission('demo.view'));

        self::assertTrue($caller->holds('demo.view'));
        self::assertTrue($caller->holds('demo.view', new SecuredResource('item', '7')));
        self::assertFalse($caller->holds('demo.change'));
    }

    #[Test]
    public function a_permission_held_on_a_resource_holds_on_that_resource_only(): void
    {
        $caller = self::caller(true, new HeldPermission('demo.view', 'item', '7'));

        self::assertTrue($caller->holds('demo.view', new SecuredResource('item', '7')));
        self::assertFalse($caller->holds('demo.view', new SecuredResource('item', '8')), 'another id');
        self::assertFalse($caller->holds('demo.view', new SecuredResource('shelf', '7')), 'another kind');
        self::assertFalse($caller->holds('demo.view'), 'no resource');
    }

    #[Test]
    public function an_account_not_active_holds_nothing(): void
    {
        self::assertFalse(self::caller(false, new HeldPermission('demo.view'))->holds('demo.view'));
    }

    #[Test]
    public function a_caller_is_its_account_with_no_symfony_roles(): void
    {
        $caller = self::caller(true);

        self::assertSame(AccountIdentity::of('https://id.example.com', 'anna'), $caller->getUserIdentifier());
        self::assertSame([], $caller->getRoles());
    }

    #[Test]
    public function a_resource_is_named_by_its_kind_and_id(): void
    {
        foreach (['', 'Item', 'item kind', '-item'] as $kind) {
            try {
                new SecuredResource($kind, '7');
                self::fail(\sprintf('Kind "%s" accepted', $kind));
            } catch (\InvalidArgumentException) {
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        new SecuredResource('item', '');
    }

    private static function caller(bool $active, HeldPermission ...$permissions): Caller
    {
        return new Caller(AccountIdentity::of('https://id.example.com', 'anna'), 'https://id.example.com', 'anna', true, $active, null, array_values($permissions));
    }
}
