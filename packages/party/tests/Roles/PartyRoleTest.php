<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Roles;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PartyRoleTest extends TestCase
{
    #[Test]
    public function should_create_party_role_with_given_party_id_and_role(): void
    {
        // given
        $partyId = PartyId::random();
        $role = $this->makeRole('admin');

        // when
        $partyRole = new PartyRole($partyId, $role);

        // then
        $this->assertTrue($partyId->equals($partyRole->partyId));
        $this->assertTrue($role->equals($partyRole->role));
    }

    #[Test]
    public function should_create_party_role_via_factory_with_role_instance(): void
    {
        // given
        $partyId = PartyId::random();
        $role = $this->makeRole('editor');

        // when
        $partyRole = PartyRole::of($partyId, $role);

        // then
        $this->assertTrue($partyId->equals($partyRole->partyId));
        $this->assertTrue($role->equals($partyRole->role));
    }

    private function makeRole(string $name): Role
    {
        $roleName = new class ($name) extends RoleName {
            public function __construct(private readonly string $value) {}

            public static function from(string $value): self
            {
                return new self($value);
            }

            public function __toString(): string
            {
                return $this->value;
            }
        };

        return new Role($roleName);
    }
}
