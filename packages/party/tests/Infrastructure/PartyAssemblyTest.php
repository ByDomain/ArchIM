<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure;

use ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy;
use ArchIM\Party\Address\AddressDefiningPolicy\NoDuplicateAddressesPolicy;
use ArchIM\Party\Capability\CapabilityDefiningPolicy\AlwaysAllowCapabilityDefiningPolicy;
use ArchIM\Party\Capability\CapabilityDefiningPolicy\CapabilityDefiningPolicy;
use ArchIM\Party\Infrastructure\PersonalData\PartyPersonalDataKeys;
use ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\AlwaysAllowPartyRelationshipDefiningPolicy;
use ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\PartyRelationshipDefiningPolicy;
use ArchIM\PersonalData\DbalPersonalDataKeys;
use ArchIM\PersonalData\PersonalDataKeys;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The assembly without a database; `PartyDatabase` runs the integration tests on it. */
final class PartyAssemblyTest extends TestCase
{
    /** @return iterable<string, array{string, class-string, class-string}> */
    public static function ports(): iterable
    {
        yield 'address policy' => [AddressDefiningPolicy::class, AddressDefiningPolicy::class, NoDuplicateAddressesPolicy::class];
        yield 'capability policy' => [CapabilityDefiningPolicy::class, CapabilityDefiningPolicy::class, AlwaysAllowCapabilityDefiningPolicy::class];
        yield 'relationship policy' => [PartyRelationshipDefiningPolicy::class, PartyRelationshipDefiningPolicy::class, AlwaysAllowPartyRelationshipDefiningPolicy::class];
        yield 'personal data keys, under party\'s own id' => ['party.personal_data_keys', PersonalDataKeys::class, DbalPersonalDataKeys::class];
    }

    /**
     * @param class-string $interface
     * @param class-string $default
     */
    #[Test]
    #[DataProvider('ports')]
    public function a_port_has_a_default_under_its_service_id(string $id, string $interface, string $default): void
    {
        $assembly = new PartyAssembly();

        self::assertSame($interface, $assembly->ports()[$id] ?? null);
        self::assertSame($default, $assembly->port($id, self::connectionFactory())::class);
    }

    #[Test]
    public function the_ports_are_those_listed(): void
    {
        self::assertSame(
            [AddressDefiningPolicy::class, CapabilityDefiningPolicy::class, PartyRelationshipDefiningPolicy::class, PartyPersonalDataKeys::SERVICE],
            array_keys(new PartyAssembly()->ports()),
        );
    }

    #[Test]
    public function a_service_id_that_is_not_a_port_has_no_default(): void
    {
        $this->expectExceptionMessage('Party has no port ' . PersonalDataKeys::class);

        new PartyAssembly()->port(PersonalDataKeys::class, self::connectionFactory());
    }

    #[Test]
    public function the_module_is_reached_at_its_name_and_resolved_from_its_namespace(): void
    {
        $assembly = new PartyAssembly();

        self::assertSame('party', $assembly->name());
        self::assertSame(['ArchIM\Party'], $assembly->namespaces());
    }

    private static function connectionFactory(): DbalConnectionFactory
    {
        return new DbalConnectionFactory('pgsql://archim:archim@localhost:1/none');
    }
}
