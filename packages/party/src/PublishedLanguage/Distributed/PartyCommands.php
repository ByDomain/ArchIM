<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Distributed;

/**
 * The commands Party accepts from other deployments over the Distributed Bus (ADR 0012), JSON with a schema in Party's
 * contract package (`packages/party-contract/schema/distributed/`, ADR 0013):
 * `DistributedBus::sendCommand(PartyCommands::SERVICE, PartyCommands::REGISTER_PERSON, $json, 'application/json')`.
 * The sender chooses the party id, so a repeated command registers nobody twice; with a `replyTo` the outcome
 * (`PartyCommandOutcome`) is sent there once Party's change committed.
 */
final class PartyCommands
{
    /** Ecotone service name of the Party deployment. */
    public const string SERVICE = 'party';

    public const string REGISTER_PERSON = 'party.register_person';
    public const string REGISTER_ORGANIZATION = 'party.register_organization';
    public const string ADD_ROLE = 'party.add_role';
}
