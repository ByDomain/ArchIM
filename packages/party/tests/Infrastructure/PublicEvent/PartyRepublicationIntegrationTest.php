<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\PublicEvent;

use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use ByDomain\ArchIM\Messaging\Republication\RepublicationGateway;
use ByDomain\ArchIM\Messaging\Republication\RepublishedPublicEventReceiver;
use ByDomain\ArchIM\Messaging\Republication\RepublishPublicEvents;
use ByDomain\ArchIM\Party\Address\AddressUseType;
use ByDomain\ArchIM\Party\Address\EmailAddress;
use ByDomain\ArchIM\Party\Address\EmailAddressDetails;
use ByDomain\ArchIM\Party\Fixture\RecordingDistributedBus;
use ByDomain\ArchIM\Party\Infrastructure\PartyDatabase;
use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\Organization\OrganizationNameUse;
use ByDomain\ArchIM\Party\Person\PersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressesGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\DefineAddress;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\ErasePersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RegisterCompany;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RegisterPerson;
use ByDomain\ArchIM\Party\PublishedLanguage\OrganizationGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\PublishedLanguage\PersonGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent\PersonRegistered;
use ByDomain\ArchIM\Party\PublishedLanguage\RepublishablePublicEvents;
use ByDomain\ArchIM\Party\RegisteredIdentifier\Pesel;
use ByDomain\ArchIM\Party\RegisteredIdentifier\TaxNumber;
use ByDomain\ArchIM\Party\Roles\Client;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Party's history re-published to a consumer (ADR 0010) on real PostgreSQL: every public event of Party's parties
 * comes out again with the payload and the `public.eventId` of its live publication, in the republication outbox and
 * addressed to the consumer; a person's erased personal data comes out erased. Sending to the consumer is covered by
 * Messaging's `RepublicationIntegrationTest`.
 */
#[Group('integration')]
final class PartyRepublicationIntegrationTest extends TestCase
{
    private const string REGISTERED_AT = '2026-11-02T09:00:00+00:00';
    private const string ERASED_AT = '2026-11-20T15:30:00+00:00';

    protected function setUp(): void
    {
        PartyDatabase::requireDatabase($this);
        PartyDatabase::clearChannel(OutboxConfig::CHANNEL);
        PartyDatabase::clearChannel(OutboxConfig::REPUBLICATION);
    }

    protected function tearDown(): void
    {
        PartyDatabase::clearChannel(OutboxConfig::REPUBLICATION);
    }

    #[Test]
    public function the_history_comes_out_as_it_was_published_with_erased_personal_data_erased(): void
    {
        $bus = new RecordingDistributedBus();
        $ecotone = PartyDatabase::bootstrap($bus);
        $at = new \DateTimeImmutable(self::REGISTERED_AT);
        $person = PartyId::random();
        $organization = PartyId::random();
        $erased = PartyId::random();
        $persons = $ecotone->getGateway(PersonGateway::class);
        $persons->register(new RegisterPerson($person, new PersonalData('Jan', 'Nowak'), $at, [Client::asRole()], [new Pesel('9' . random_int(1000000000, 9999999999))]));
        $ecotone->getGateway(AddressesGateway::class)->defineAddress(new DefineAddress($person, new EmailAddress(AddressId::random(), $person, EmailAddressDetails::of('jan.' . bin2hex(random_bytes(4)) . '@example.com'), [AddressUseType::CONTACT]), $at));
        $ecotone->getGateway(OrganizationGateway::class)->registerCompany(new RegisterCompany($organization, [OrganizationName::of('ACME ' . bin2hex(random_bytes(4)), OrganizationNameUse::general)], $at, [], [new TaxNumber('PL5260250274')]));
        $persons->register(new RegisterPerson($erased, new PersonalData('Ewa', 'Zapomniana'), $at));
        $persons->erasePersonalData(new ErasePersonalData($erased, new \DateTimeImmutable(self::ERASED_AT)));
        $ours = [(string) $person, (string) $organization, (string) $erased];
        $live = $this->of($ours, PartyDatabase::waitingIn(OutboxConfig::CHANNEL));

        $ecotone->getGateway(RepublicationGateway::class)->republish(new RepublishPublicEvents('product', RepublishablePublicEvents::PUBLIC_EVENTS));
        $republished = $this->of($ours, PartyDatabase::waitingIn(OutboxConfig::REPUBLICATION));

        self::assertSame([['product', RepublishedPublicEventReceiver::PROBE]], array_map(static fn(array $sent): array => [$sent['service'], $sent['routingKey']], $bus->sentCommands), 'the consumer probed first');
        self::assertCount(5, $live, 'two registrations, an address, a registration and an erasure');
        self::assertSame(['product'], array_values(array_unique(array_column($republished, 'consumer'))), 'addressed to the consumer');
        self::assertSame(
            self::byEventId(array_map(self::withoutConsumer(...), $this->withNamesOf($erased, $live, '', ''))),
            self::byEventId(array_map(self::withoutConsumer(...), $republished)),
            'the live publication, by event id, payload and moment of the fact; stream by stream, so in another order',
        );
    }

    #[Test]
    public function only_the_requested_public_events_are_re_published(): void
    {
        $ecotone = PartyDatabase::bootstrap();
        $person = PartyId::random();
        $ecotone->getGateway(PersonGateway::class)->register(new RegisterPerson($person, new PersonalData('Jan', 'Nowak'), new \DateTimeImmutable(self::REGISTERED_AT)));

        $ecotone->getGateway(RepublicationGateway::class)->republish(new RepublishPublicEvents('product', [PersonRegistered::PUBLIC_NAME]));

        self::assertSame([PersonRegistered::PUBLIC_NAME], array_values(array_unique(array_column(PartyDatabase::waitingIn(OutboxConfig::REPUBLICATION), 'name'))));
    }

    /**
     * The messages about the given parties, in the order they were stored.
     *
     * @param list<string> $parties
     * @param list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}> $messages
     *
     * @return list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}>
     */
    private function of(array $parties, array $messages): array
    {
        return array_values(array_filter(
            $messages,
            static fn(array $message): bool => \in_array($message['payload']['partyId'] ?? $message['payload']['id'], $parties, true),
        ));
    }

    /**
     * The live messages with the names the erased person's registration is re-published with.
     *
     * @param list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}> $messages
     *
     * @return list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}>
     */
    private function withNamesOf(PartyId $erased, array $messages, string $firstName, string $lastName): array
    {
        return array_map(static function (array $message) use ($erased, $firstName, $lastName): array {
            if ($message['name'] === PersonRegistered::PUBLIC_NAME && $message['payload']['id'] === (string) $erased) {
                self::assertSame(['Ewa', 'Zapomniana'], [$message['payload']['firstName'], $message['payload']['lastName']], 'published live with the name');
                $message['payload']['firstName'] = $firstName;
                $message['payload']['lastName'] = $lastName;
            }

            return $message;
        }, $messages);
    }

    /**
     * @param list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>}> $messages
     *
     * @return array<string, array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>}>
     */
    private static function byEventId(array $messages): array
    {
        $byId = array_column($messages, null, 'eventId');
        ksort($byId);

        return $byId;
    }

    /**
     * @param array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string} $message
     *
     * @return array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>}
     */
    private static function withoutConsumer(array $message): array
    {
        unset($message['consumer']);

        return $message;
    }
}
