<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure;

use ArchIM\Messaging\Assembly\ModuleAssembly;
use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy;
use ArchIM\Party\Address\AddressDefiningPolicy\NoDuplicateAddressesPolicy;
use ArchIM\Party\Capability\CapabilityDefiningPolicy\AlwaysAllowCapabilityDefiningPolicy;
use ArchIM\Party\Capability\CapabilityDefiningPolicy\CapabilityDefiningPolicy;
use ArchIM\Party\Infrastructure\Config\PartyConfig;
use ArchIM\Party\Infrastructure\PersonalData\PartyPersonalDataKeys;
use ArchIM\Party\Infrastructure\PublicEvent\PartyHistory;
use ArchIM\Party\Infrastructure\ReadModel\AddressesProjection;
use ArchIM\Party\Infrastructure\ReadModel\PartiesProjection;
use ArchIM\Party\Infrastructure\ReadModel\RegisteredPartiesInTheirRolesPolicy;
use ArchIM\Party\Infrastructure\ReadModel\RelationshipsProjection;
use ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\PartyRelationshipDefiningPolicy;
use ArchIM\PersonalData\PersonalDataKeys;
use Interop\Queue\ConnectionFactory;

/**
 * Party in a deployment (ADR 0024): its namespace, its policies with their defaults (no duplicate addresses; any
 * capability; relationships between registered parties in the roles they hold), its keys of personal data in its own table under its own service id (ADR 0008), the AMQP channel of its
 * replies (ADR 0012), its migration and its history (ADR 0010).
 */
final class PartyAssembly implements ModuleAssembly
{
    public const string NAME = 'party';

    public function name(): string
    {
        return self::NAME;
    }

    public function namespaces(): array
    {
        return ['ArchIM\Party'];
    }

    public function ports(): array
    {
        return [
            AddressDefiningPolicy::class => AddressDefiningPolicy::class,
            CapabilityDefiningPolicy::class => CapabilityDefiningPolicy::class,
            PartyRelationshipDefiningPolicy::class => PartyRelationshipDefiningPolicy::class,
            PartyPersonalDataKeys::SERVICE => PersonalDataKeys::class,
        ];
    }

    public function port(string $id, ConnectionFactory $connectionFactory): object
    {
        return match ($id) {
            AddressDefiningPolicy::class => new NoDuplicateAddressesPolicy(),
            CapabilityDefiningPolicy::class => new AlwaysAllowCapabilityDefiningPolicy(),
            PartyRelationshipDefiningPolicy::class => new RegisteredPartiesInTheirRolesPolicy($connectionFactory),
            PartyPersonalDataKeys::SERVICE => PartyPersonalDataKeys::in($connectionFactory),
            default => throw new \InvalidArgumentException(\sprintf('Party has no port %s', $id)),
        };
    }

    public function extensionObjects(): array
    {
        return PartyConfig::extensionObjects();
    }

    /**
     * The tables read before their projection may have run: the keys of personal data, the parties (read by
     * `PartyCommandsReceiver` and the relationship policy), the addresses and the relationships (listed by the HTTP API
     * before there are any).
     */
    public function schemaSql(): array
    {
        return [...PartyPersonalDataKeys::schemaSql(), ...PartiesProjection::schemaSql(), ...$this->addressesSchemaSql(), ...$this->relationshipsSchemaSql()];
    }

    /** The addresses' table, part of `schemaSql()`, for deployments that ran its earlier list. */
    public function addressesSchemaSql(): array
    {
        return AddressesProjection::schemaSql();
    }

    /**
     * The relationships' table, part of `schemaSql()`, for deployments that ran its earlier lists.
     *
     * @return list<string>
     */
    public function relationshipsSchemaSql(): array
    {
        return RelationshipsProjection::schemaSql();
    }

    public function republishableHistory(): RepublishableHistory
    {
        return PartyHistory::republishable();
    }
}
