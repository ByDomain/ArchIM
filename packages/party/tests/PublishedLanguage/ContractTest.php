<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage;

use ByDomain\ArchIM\Contract\Party\PartyContract;
use ByDomain\ArchIM\FlowTestSupportMother;
use ByDomain\ArchIM\Messaging\Contract\JsonSchemaContract;
use ByDomain\ArchIM\Messaging\PublicEvent as PublicEventContract;
use ByDomain\ArchIM\Messaging\PublicEventPayload;
use ByDomain\ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy;
use ByDomain\ArchIM\Party\Address\AddressDefiningPolicy\NoDuplicateAddressesPolicy;
use ByDomain\ArchIM\Party\Capability\CapabilityDefiningPolicy\AlwaysAllowCapabilityDefiningPolicy;
use ByDomain\ArchIM\Party\Capability\CapabilityDefiningPolicy\CapabilityDefiningPolicy;
use ByDomain\ArchIM\Party\Fixture\EveryPublicEvent;
use ByDomain\ArchIM\Party\Fixture\PartyDirectoryConsumer;
use ByDomain\ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\AlwaysAllowPartyRelationshipDefiningPolicy;
use ByDomain\ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\PartyRelationshipDefiningPolicy;
use ByDomain\ArchIM\Party\PartyServices;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The contracts of Party's public events from both sides: what Party publishes matches the JSON schemas, and a consumer
 * in another deployment reads every example the schemas give.
 */
final class ContractTest extends TestCase
{
    public const string SCHEMAS = PartyContract::PUBLIC_EVENTS;
    private const string DEFINITIONS = 'party.definitions.json';

    /** @return iterable<string, array{string}> */
    public static function schemas(): iterable
    {
        foreach (glob(self::SCHEMAS . 'public.party.*.json') ?: [] as $file) {
            yield basename($file) => [$file];
        }
    }

    #[Test]
    #[DataProvider('schemas')]
    public function every_example_of_a_schema_matches_it(string $schemaFile): void
    {
        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            JsonSchemaContract::assertMatches($schemaFile, $example);
        }
    }

    #[Test]
    public function every_public_event_has_a_schema_named_after_it_and_no_schema_is_left_over(): void
    {
        $names = [];
        foreach (glob(__DIR__ . '/../../src/PublishedLanguage/PublicEvent/*.php') ?: [] as $file) {
            /** @var class-string<PublicEventContract> $class */
            $class = __NAMESPACE__ . '\\PublicEvent\\' . basename($file, '.php');
            $names[] = $class::publicName() . '.json';
        }

        self::assertEqualsCanonicalizing($names, array_keys(iterator_to_array(self::schemas())));
        self::assertFileExists(self::SCHEMAS . self::DEFINITIONS);
    }

    /** A new public event is re-publishable to a consumer deployed later (ADR 0010) unless it starts work elsewhere. */
    #[Test]
    public function every_public_event_with_a_schema_can_be_re_published(): void
    {
        $schemas = array_map(static fn(string $file): string => basename($file, '.json'), glob(self::SCHEMAS . 'public.*.json') ?: []);

        self::assertEqualsCanonicalizing($schemas, RepublishablePublicEvents::PUBLIC_EVENTS);
    }

    #[Test]
    public function every_public_event_party_publishes_matches_its_schema(): void
    {
        $ecotone = self::inMemoryParty();

        EveryPublicEvent::publish($ecotone);

        $published = array_values(array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof PublicEventContract));
        self::assertEqualsCanonicalizing(
            array_keys(iterator_to_array(self::schemas())),
            array_values(array_unique(array_map(static fn(PublicEventContract $event): string => $event::publicName() . '.json', $published))),
            'the scenario publishes every kind of public event',
        );
        foreach ($published as $event) {
            JsonSchemaContract::assertMatches(self::SCHEMAS . $event::publicName() . '.json', json_decode(PublicEventPayload::toJson($event), true, flags: \JSON_THROW_ON_ERROR));
        }
    }

    #[Test]
    #[DataProvider('schemas')]
    public function a_consumer_in_another_deployment_reads_every_example(string $schemaFile): void
    {
        $publicName = basename($schemaFile, '.json');
        $consumer = new PartyDirectoryConsumer();

        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            $consumer->receive($publicName, $example);
        }

        // every field the consumer reads is required by the schema: a missing one fails the test with a warning
        $this->addToAssertionCount(1);
    }

    #[Test]
    public function a_consumer_in_another_deployment_follows_parties_from_what_party_publishes(): void
    {
        $ecotone = self::inMemoryParty();
        EveryPublicEvent::publish($ecotone);
        $consumer = new PartyDirectoryConsumer();

        foreach ($ecotone->getRecordedEvents() as $event) {
            if ($event instanceof PublicEventContract) {
                $consumer->receive($event::publicName(), json_decode(PublicEventPayload::toJson($event), true, flags: \JSON_THROW_ON_ERROR));
            }
        }

        $parties = array_values($consumer->parties);
        self::assertSame(['Jan Nowak', 'ACME', null], array_column($parties, 'name'), 'the third person was erased');
        self::assertSame([['client'], ['head-office'], []], array_column($parties, 'roles'));
        self::assertSame([['PESEL' => '44051401359', 'PASSPORT' => 'AB1234567'], ['VAT' => 'PL5260250274'], []], array_column($parties, 'identifiers'));
        self::assertSame([['GLN'], ['GEO'], []], array_map(static fn(array $party): array => array_column($party['addresses'], 'type'), $parties), 'the e-mail was removed, the office updated in place');
        self::assertSame('3', array_values($parties[1]['addresses'])[0]['flat']);
        self::assertSame('customer of', array_values($consumer->relationships)[0]['name']);
        self::assertNotNull(array_values($consumer->relationships)[0]['validTo'], 'invalidated');
    }

    #[Test]
    public function schemas_reject_what_a_consumer_could_not_read(): void
    {
        $example = JsonSchemaContract::examples(self::SCHEMAS . 'public.party.address_defined.json')[0];

        JsonSchemaContract::assertRejects(self::SCHEMAS . 'public.party.address_defined.json', ['type' => 'EMAIL', 'details' => ['gln' => '5901234123457']] + $example);
        JsonSchemaContract::assertRejects(self::SCHEMAS . 'public.party.address_defined.json', ['type' => 'POSTAL'] + $example);
        JsonSchemaContract::assertRejects(self::SCHEMAS . 'public.party.person_registered.json', ['registeredAt' => '25.11.2026'] + JsonSchemaContract::examples(self::SCHEMAS . 'public.party.person_registered.json')[0]);
        $capability = JsonSchemaContract::examples(self::SCHEMAS . 'public.party.capability_added.json')[0];
        JsonSchemaContract::assertRejects(self::SCHEMAS . 'public.party.capability_added.json', ['scopes' => [['scopeType' => 'QUANTITY', 'data' => ['maxQuantity' => 5]]]] + $capability);
    }

    private static function inMemoryParty(): FlowTestSupport
    {
        return FlowTestSupportMother::createBuilder()
            ->withClassesToResolve(PartyServices::modelClasses())
            ->withContainer([
                ...PartyServices::all(),
                AddressDefiningPolicy::class => new NoDuplicateAddressesPolicy(),
                CapabilityDefiningPolicy::class => new AlwaysAllowCapabilityDefiningPolicy(),
                PartyRelationshipDefiningPolicy::class => new AlwaysAllowPartyRelationshipDefiningPolicy(),
            ])
            ->withInMemoryEventSourcedRepository()
            ->build();
    }
}
