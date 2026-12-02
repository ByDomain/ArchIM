<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Distributed;

use ByDomain\ArchIM\Contract\Party\PartyContract;
use ByDomain\ArchIM\Messaging\Contract\JsonSchemaContract;
use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use ByDomain\ArchIM\Messaging\Reply\ReplyTo;
use ByDomain\ArchIM\Party\Fixture\RecordingDistributedBus;
use ByDomain\ArchIM\Party\Infrastructure\Config\PartyConfig;
use ByDomain\ArchIM\Party\Infrastructure\PartyDatabase;
use ByDomain\ArchIM\Party\Party;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\ErasePersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\Distributed\PartyCommands;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\PublishedLanguage\PersonGateway;
use ByDomain\ArchIM\Party\ReadModel\PartyQueriesGateway;
use ByDomain\ArchIM\Party\ReadModel\PartyRecord;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Modelling\CommandBus;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The commands Party accepts from other deployments, on real PostgreSQL (ADR 0012): as JSON, in the command's
 * transaction, idempotent on the party id the sender chose, the outcome sent to `replyTo` from `party.replies` over the
 * Distributed Bus.
 */
#[Group('integration')]
final class PartyCommandsIntegrationTest extends TestCase
{
    private const string SCHEMAS = PartyContract::DISTRIBUTED;

    private RecordingDistributedBus $bus;

    private FlowTestSupport $ecotone;

    protected function setUp(): void
    {
        PartyDatabase::requireDatabase($this);
        PartyDatabase::clearChannel(OutboxConfig::durableChannelName(PartyConfig::REPLIES));
        $this->ecotone = PartyDatabase::bootstrap($this->bus = new RecordingDistributedBus());
    }

    #[Test]
    public function a_person_is_registered_once_however_often_the_registration_comes_and_the_outcome_is_sent_each_time(): void
    {
        $person = PartyId::random();
        $registration = ['partyId' => (string) $person, 'firstName' => 'Ewa', 'lastName' => 'Nowak', 'registeredAt' => '2026-12-01T11:00:00.000000+01:00', 'roles' => ['client']] + self::replyTo('first');

        $this->send(PartyCommands::REGISTER_PERSON, $registration);
        $this->send(PartyCommands::REGISTER_PERSON, ['replyTo' => self::replyTo('again')['replyTo']] + $registration);

        $record = $this->party($person);
        self::assertSame(['Ewa', 'Nowak', ['client']], [$record->firstName, $record->lastName, $record->roles]);
        $table = PartyDatabase::connection()->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [Party::STREAM]);
        self::assertSame(['2026-12-01T10:00:00.000000+00:00'], PartyDatabase::connection()->fetchFirstColumn(\sprintf("SELECT payload->>'registeredAt' FROM %s WHERE metadata->>'_aggregate_id' = ?", $table), [(string) $person]), 'converted to UTC where it enters Party');
        self::assertSame(1, PartyDatabase::eventsOf(Party::STREAM, (string) $person), 'registered once');
        self::assertSame([
            ['registered', null, ['step' => 'first']],
            ['registered', null, ['step' => 'again']],
        ], array_map(static fn(array $reply): array => [$reply['payload']['outcome'], $reply['payload']['reason'], $reply['payload']['context']], $this->replies()));
    }

    #[Test]
    public function a_registration_with_other_data_is_refused_and_changes_nothing(): void
    {
        $person = PartyId::random();
        $this->send(PartyCommands::REGISTER_PERSON, ['partyId' => (string) $person, 'firstName' => 'Ewa', 'lastName' => 'Nowak', 'registeredAt' => '2026-12-01T10:00:00+00:00']);

        $this->send(PartyCommands::REGISTER_PERSON, ['partyId' => (string) $person, 'firstName' => 'Ewa', 'lastName' => 'Kowalska', 'registeredAt' => '2026-12-01T10:00:00+00:00'] + self::replyTo('second'));
        $this->send(PartyCommands::REGISTER_ORGANIZATION, ['partyId' => (string) $person, 'name' => 'Nowak', 'registeredAt' => '2026-12-01T10:00:00+00:00'] + self::replyTo('as an organization'));
        $this->send(PartyCommands::REGISTER_PERSON, ['partyId' => (string) $person, 'firstName' => 'Ewa', 'lastName' => 'Nowak', 'registeredAt' => '2026-12-01T10:00:00+00:00', 'roles' => ['client']] + self::replyTo('with a role not held'));

        self::assertSame(['Nowak', []], [$this->party($person)->lastName, $this->party($person)->roles]);
        self::assertSame(1, PartyDatabase::eventsOf(Party::STREAM, (string) $person));
        self::assertSame(
            array_fill(0, 3, ['refused', \sprintf('Party %s is already registered with other data', $person)]),
            array_map(static fn(array $reply): array => [$reply['payload']['outcome'], $reply['payload']['reason']], $this->replies()),
        );
    }

    /** The comparison is with the person as it is now; a sender treats this refusal after `registered` as done. */
    #[Test]
    public function a_registration_repeated_after_the_person_was_erased_is_refused(): void
    {
        $person = PartyId::random();
        $registration = ['partyId' => (string) $person, 'firstName' => 'Ewa', 'lastName' => 'Nowak', 'registeredAt' => '2026-12-01T10:00:00+00:00'];
        $this->send(PartyCommands::REGISTER_PERSON, $registration + self::replyTo('first'));
        $this->ecotone->getGateway(PersonGateway::class)->erasePersonalData(new ErasePersonalData($person, new \DateTimeImmutable('2026-12-05T10:00:00+00:00')));

        $this->send(PartyCommands::REGISTER_PERSON, $registration + self::replyTo('after the erasure'));

        self::assertSame(['registered', 'refused'], array_map(static fn(array $reply): string => $reply['payload']['outcome'], $this->replies()));
        self::assertNull($this->party($person)->lastName, 'not given again by a repeated registration');
    }

    #[Test]
    public function an_organization_is_registered_and_a_role_added_once(): void
    {
        $organization = PartyId::random();
        $this->send(PartyCommands::REGISTER_ORGANIZATION, ['partyId' => (string) $organization, 'name' => 'ACME sp. z o.o.', 'registeredAt' => '2026-12-01T10:00:00+00:00'] + self::replyTo('register'));
        $this->send(PartyCommands::REGISTER_ORGANIZATION, ['partyId' => (string) $organization, 'name' => 'ACME sp. z o.o.', 'registeredAt' => '2026-12-01T10:00:00+00:00'] + self::replyTo('register again'));

        $this->send(PartyCommands::ADD_ROLE, ['partyId' => (string) $organization, 'role' => 'client', 'addedAt' => '2026-12-02T10:00:00+00:00'] + self::replyTo('role'));
        $this->send(PartyCommands::ADD_ROLE, ['partyId' => (string) $organization, 'role' => 'client', 'addedAt' => '2026-12-03T10:00:00+00:00'] + self::replyTo('role again'));

        self::assertSame(['client'], $this->party($organization)->roles);
        self::assertSame(2, PartyDatabase::eventsOf(Party::STREAM, (string) $organization), 'registered, role added');
        self::assertSame(['registered', 'registered', 'role_added', 'role_added'], array_map(static fn(array $reply): string => $reply['payload']['outcome'], $this->replies()));
    }

    #[Test]
    public function what_party_cannot_carry_out_is_refused_with_the_reason_rather_than_retried(): void
    {
        $person = PartyId::random();

        $this->send(PartyCommands::ADD_ROLE, ['partyId' => (string) $person, 'role' => 'client', 'addedAt' => '2026-12-02T10:00:00+00:00'] + self::replyTo('unknown party'));
        $this->send(PartyCommands::REGISTER_PERSON, ['partyId' => (string) $person, 'firstName' => 'Ewa', 'lastName' => 'Nowak', 'registeredAt' => '2026-12-01T10:00:00+00:00', 'roles' => ['king']] + self::replyTo('unknown role'));
        $this->send(PartyCommands::REGISTER_PERSON, ['partyId' => 'client-7', 'firstName' => 'Ewa', 'lastName' => 'Nowak', 'registeredAt' => '2026-12-01T10:00:00+00:00'] + self::replyTo('not an id'), matchesSchema: false);
        $this->send(PartyCommands::REGISTER_PERSON, ['partyId' => (string) $person, 'firstName' => 'Ewa', 'lastName' => 'Nowak', 'registeredAt' => '2026-12-01T10:00:00+00:00']);

        self::assertSame([
            ['refused', \sprintf('Party %s is not registered', $person)],
            ['refused', 'Unknown role name: king'],
            ['refused', 'Invalid UUID string: client-7'],
        ], array_map(static fn(array $reply): array => [$reply['payload']['outcome'], $reply['payload']['reason']], $this->replies()), 'no reply without replyTo');
        self::assertSame('Nowak', $this->party($person)->lastName, 'a refusal leaves nothing behind');
    }

    /**
     * As another deployment sends it; a command its schema rejects is sent too, as a sender not checking it would.
     *
     * @param array<string, mixed> $command
     */
    private function send(string $name, array $command, bool $matchesSchema = true): void
    {
        if ($matchesSchema) {
            JsonSchemaContract::assertMatches(self::SCHEMAS . $name . '.json', $command);
        }
        $this->ecotone->getGateway(CommandBus::class)->sendWithRouting($name, json_encode($command, \JSON_THROW_ON_ERROR), MediaType::APPLICATION_JSON);
    }

    /** @return array{replyTo: array<string, mixed>} */
    private static function replyTo(string $step): array
    {
        return ['replyTo' => new ReplyTo('crm.lead.party_registered', ['leadId' => '7c9e6679-7425-40de-944b-e07fc1f90ae7'], ['step' => $step], 'crm')->toArray()];
    }

    /** @return list<array{payload: array<string, mixed>}> the replies sent, each checked against its schema and address */
    private function replies(): array
    {
        $outbox = OutboxConfig::durableChannelName(PartyConfig::REPLIES);
        $written = (int) PartyDatabase::connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [$outbox]);
        $this->ecotone->run($outbox, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));
        $this->ecotone->run(PartyConfig::REPLIES, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));
        $replies = [];
        foreach ($this->bus->sentCommands as $sent) {
            self::assertSame(['crm', 'crm.lead.party_registered', MediaType::APPLICATION_JSON], [$sent['service'], $sent['routingKey'], $sent['mediaType']]);
            self::assertSame('7c9e6679-7425-40de-944b-e07fc1f90ae7', $sent['metadata'][ReplyTo::targetHeader('leadId')]);
            $payload = json_decode($sent['payload'], true, flags: \JSON_THROW_ON_ERROR);
            JsonSchemaContract::assertMatches(self::SCHEMAS . 'party.command_outcome.json', $payload);
            $replies[] = ['payload' => $payload + ['context' => []]];
        }
        $this->bus->sentCommands = [];
        self::assertSame($written, \count($replies), 'every reply was written to the outbox in the command\'s transaction');

        return $replies;
    }

    private function party(PartyId $party): PartyRecord
    {
        return $this->ecotone->getGateway(PartyQueriesGateway::class)->party($party) ?? self::fail('Not registered: ' . $party);
    }
}
