<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Distributed;

use Assert\Assertion;
use ByDomain\ArchIM\Messaging\Reply\ReplySender;
use ByDomain\ArchIM\Messaging\Reply\ReplyTo;
use ByDomain\ArchIM\Party\Infrastructure\Config\PartyConfig;
use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\Organization\OrganizationNameUse;
use ByDomain\ArchIM\Party\Person\PersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRole;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RegisterCompany;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RegisterPerson;
use ByDomain\ArchIM\Party\PublishedLanguage\Distributed\PartyCommandOutcome;
use ByDomain\ArchIM\Party\PublishedLanguage\Distributed\PartyCommands;
use ByDomain\ArchIM\Party\PublishedLanguage\OrganizationGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\PublishedLanguage\PersonGateway;
use ByDomain\ArchIM\Party\ReadModel\PartyKind;
use ByDomain\ArchIM\Party\ReadModel\PartyQueriesGateway;
use ByDomain\ArchIM\Party\ReadModel\PartyRecord;
use ByDomain\ArchIM\Party\Roles\Role;
use Ecotone\Messaging\Attribute\Asynchronous;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\Distributed;
use Ecotone\Modelling\CommandBus;
use Ecotone\Modelling\DistributedBus;

/**
 * The commands Party accepts from other deployments (ADR 0012), translated to Party's own commands. Each is idempotent
 * on the party id the sender chose: a registration of a party already registered with the same data (the kind, the
 * name, every role asked for held) gets the outcome of the first one; with other data it is refused with the reason and
 * the party is never overwritten. The comparison is with the party as it is now: after its personal data was erased or
 * a role removed, a repeated registration is refused. Adding a role the party already has gives the same outcome as
 * adding it. A command Party cannot carry out (an unknown role, a blank name, an unknown party) is refused, not
 * retried. Refusals (`PartyCommandRefused`) are all decided before Party's gateways are called: an exception from
 * inside a gateway may follow a failed statement, which leaves the transaction aborted, so it is never turned into a
 * refusal but retried.
 *
 * Whether a party is registered is read from Party's own read model, kept in the command's transaction; two copies of
 * a registration delivered at once make one fail on the event store and be retried, which then sees the first.
 *
 * The outcome goes to the command's `replyTo`, if any, through the durable `party.replies`: written in this
 * transaction, sent once it committed, kept while the broker is down.
 */
final class PartyCommandsReceiver
{
    public const string REPLY = 'party.distributed.reply';

    /** @param array<string, mixed> $command */
    #[Distributed]
    #[CommandHandler(PartyCommands::REGISTER_PERSON, endpointId: 'party.distributed.register_person')]
    public function registerPerson(array $command, #[Reference] PersonGateway $persons, #[Reference] PartyQueriesGateway $queries, #[Reference] CommandBus $commandBus): void
    {
        $this->handle(PartyCommands::REGISTER_PERSON, $command, $commandBus, static function (PartyId $party) use ($command, $persons, $queries): string {
            [$data, $roles, $registeredAt] = self::parsed(static fn(): array => [new PersonalData(self::name($command, 'firstName'), self::name($command, 'lastName')), self::roles($command), self::moment($command, 'registeredAt')]);
            $existing = $queries->party($party);
            if ($existing === null) {
                $persons->register(new RegisterPerson($party, $data, $registeredAt, $roles));

                return PartyCommandOutcome::REGISTERED;
            }
            self::assertSame($existing, PartyKind::PERSON, [$existing->firstName, $existing->lastName] === [$data->firstName, $data->lastName], $roles);

            return PartyCommandOutcome::REGISTERED;
        });
    }

    /** @param array<string, mixed> $command */
    #[Distributed]
    #[CommandHandler(PartyCommands::REGISTER_ORGANIZATION, endpointId: 'party.distributed.register_organization')]
    public function registerOrganization(array $command, #[Reference] OrganizationGateway $organizations, #[Reference] PartyQueriesGateway $queries, #[Reference] CommandBus $commandBus): void
    {
        $this->handle(PartyCommands::REGISTER_ORGANIZATION, $command, $commandBus, static function (PartyId $party) use ($command, $organizations, $queries): string {
            [$name, $roles, $registeredAt] = self::parsed(static fn(): array => [self::name($command, 'name'), self::roles($command), self::moment($command, 'registeredAt')]);
            $existing = $queries->party($party);
            if ($existing === null) {
                $organizations->registerCompany(new RegisterCompany($party, [OrganizationName::of($name, OrganizationNameUse::general)], $registeredAt, $roles));

                return PartyCommandOutcome::REGISTERED;
            }
            $sameName = array_any($existing->names, static fn($known): bool => $known->use === OrganizationNameUse::general->value && $known->name === $name);
            self::assertSame($existing, PartyKind::ORGANIZATION, $sameName, $roles);

            return PartyCommandOutcome::REGISTERED;
        });
    }

    /** @param array<string, mixed> $command */
    #[Distributed]
    #[CommandHandler(PartyCommands::ADD_ROLE, endpointId: 'party.distributed.add_role')]
    public function addRole(array $command, #[Reference] PersonGateway $persons, #[Reference] OrganizationGateway $organizations, #[Reference] PartyQueriesGateway $queries, #[Reference] CommandBus $commandBus): void
    {
        $this->handle(PartyCommands::ADD_ROLE, $command, $commandBus, static function (PartyId $party) use ($command, $persons, $organizations, $queries): string {
            $add = self::parsed(static function () use ($command, $party): AddRole {
                Assertion::keyExists($command, 'role', 'A role is required');

                return new AddRole($party, Role::of((string) $command['role']), self::moment($command, 'addedAt'));
            });
            $existing = $queries->party($party) ?? throw new PartyCommandRefused(\sprintf('Party %s is not registered', $party));
            match ($existing->kind) {
                PartyKind::PERSON => $persons->addRole($add),
                PartyKind::ORGANIZATION => $organizations->addRole($add),
            };

            return PartyCommandOutcome::ROLE_ADDED;
        });
    }

    #[Asynchronous(PartyConfig::REPLIES)]
    #[CommandHandler(self::REPLY, endpointId: 'party.distributed.send_reply')]
    public function sendReply(PendingReply $reply, #[Reference] CommandBus $commandBus, #[Reference] DistributedBus $distributedBus): void
    {
        new ReplySender($commandBus, $distributedBus)->reply($reply->replyTo, $reply->outcome);
    }

    /**
     * @param array<string, mixed>                $command
     * @param \Closure(PartyId): string           $carryOut the outcome
     */
    private function handle(string $name, array $command, CommandBus $commandBus, \Closure $carryOut): void
    {
        $replyTo = isset($command['replyTo']) && \is_array($command['replyTo']) ? ReplyTo::fromArray($command['replyTo']) : null;
        $partyId = \is_string($command['partyId'] ?? null) ? $command['partyId'] : '';
        try {
            $party = self::parsed(static fn(): PartyId => PartyId::ofString($partyId));
            $outcome = new PartyCommandOutcome($name, $partyId, $carryOut($party), context: $replyTo->context ?? []);
        } catch (PartyCommandRefused $refusal) {
            $outcome = PartyCommandOutcome::refused($name, $partyId, $refusal->getMessage(), $replyTo->context ?? []);
        }
        if ($replyTo !== null) {
            $commandBus->sendWithRouting(self::REPLY, new PendingReply($replyTo, $outcome));
        }
    }

    /**
     * What a command carries, read before anything is written: a value Party cannot take is a refusal.
     *
     * @template T
     *
     * @param \Closure(): T $read
     *
     * @return T
     */
    private static function parsed(\Closure $read): mixed
    {
        try {
            return $read();
        } catch (\InvalidArgumentException $invalid) {
            throw new PartyCommandRefused($invalid->getMessage(), previous: $invalid);
        }
    }

    /** @param list<Role> $roles */
    private static function assertSame(PartyRecord $existing, PartyKind $kind, bool $sameName, array $roles): void
    {
        $held = array_all($roles, static fn(Role $role): bool => \in_array((string) $role, $existing->roles, true));
        if ($existing->kind !== $kind || !$sameName || !$held) {
            throw new PartyCommandRefused(\sprintf('Party %s is already registered with other data', $existing->partyId));
        }
    }

    /** @param array<string, mixed> $command */
    private static function name(array $command, string $key): string
    {
        $name = $command[$key] ?? null;
        Assertion::string($name, \sprintf('%s is required', $key));
        Assertion::notBlank(trim($name), \sprintf('%s must not be blank', $key));

        return $name;
    }

    /**
     * @param array<string, mixed> $command
     *
     * @return list<Role>
     */
    private static function roles(array $command): array
    {
        $roles = $command['roles'] ?? [];
        Assertion::isArray($roles, 'roles is a list of role names');

        return array_values(array_map(static fn(mixed $role): Role => Role::of((string) $role), $roles));
    }

    /**
     * A moment of the sender, converted to UTC where it enters Party.
     *
     * @param array<string, mixed> $command
     */
    private static function moment(array $command, string $key): \DateTimeImmutable
    {
        Assertion::string($command[$key] ?? null, \sprintf('%s is required', $key));
        $moment = \DateTimeImmutable::createFromFormat(\DATE_RFC3339_EXTENDED, $command[$key]) ?: \DateTimeImmutable::createFromFormat(\DATE_ATOM, $command[$key]) ?: \DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s.uP', $command[$key]);
        Assertion::isInstanceOf($moment, \DateTimeImmutable::class, \sprintf('%s is not a moment: %s', $key, $command[$key]));

        return $moment->setTimezone(new \DateTimeZone('UTC'));
    }
}
