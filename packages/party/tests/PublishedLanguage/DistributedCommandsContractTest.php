<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Party\PublishedLanguage\Distributed\PartyCommandOutcome;
use ArchIM\Party\PublishedLanguage\Distributed\PartyCommands;
use ArchIM\Testing\JsonSchemaContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The JSON contracts of the commands Party accepts from other deployments and of its outcome (ADR 0012). */
final class DistributedCommandsContractTest extends TestCase
{
    public const string SCHEMAS = PartyContract::DISTRIBUTED;

    /** @return iterable<string, array{string}> */
    public static function schema_provider(): iterable
    {
        foreach (glob(self::SCHEMAS . 'party.*.json') ?: [] as $file) {
            if (!str_ends_with($file, 'definitions.json')) {
                yield basename($file) => [$file];
            }
        }
    }

    #[Test]
    #[DataProvider('schema_provider')]
    public function every_example_of_a_schema_matches_it(string $schemaFile): void
    {
        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            JsonSchemaContract::assertMatches($schemaFile, $example);
        }
    }

    #[Test]
    public function every_command_has_a_schema_named_after_it(): void
    {
        $commands = new \ReflectionClass(PartyCommands::class)->getConstants();
        unset($commands['SERVICE']);

        self::assertEqualsCanonicalizing(
            [...array_values($commands), 'party.command_outcome'],
            array_map(static fn(array $file): string => basename($file[0], '.json'), array_values(iterator_to_array(self::schema_provider()))),
        );
    }

    #[Test]
    public function every_outcome_matches_its_schema(): void
    {
        $schema = self::SCHEMAS . 'party.command_outcome.json';
        foreach ([
            new PartyCommandOutcome(PartyCommands::REGISTER_PERSON, (string) PartyId::random(), PartyCommandOutcome::REGISTERED, context: ['step' => 'conversion']),
            new PartyCommandOutcome(PartyCommands::ADD_ROLE, (string) PartyId::random(), PartyCommandOutcome::ROLE_ADDED),
            PartyCommandOutcome::refused(PartyCommands::REGISTER_ORGANIZATION, 'not-a-uuid', 'Invalid UUID string: not-a-uuid', []),
        ] as $outcome) {
            JsonSchemaContract::assertMatches($schema, json_decode(json_encode($outcome, \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR));
        }
        $example = JsonSchemaContract::examples($schema)[0];
        JsonSchemaContract::assertRejects($schema, ['outcome' => 'refused'] + $example);
        JsonSchemaContract::assertRejects($schema, ['reason' => 'why'] + $example);
    }

    #[Test]
    public function an_outcome_serialises_with_its_context(): void
    {
        self::assertSame(
            ['command' => PartyCommands::ADD_ROLE, 'partyId' => 'p-1', 'outcome' => PartyCommandOutcome::ROLE_ADDED, 'reason' => null, 'context' => ['step' => 'conversion']],
            new PartyCommandOutcome(PartyCommands::ADD_ROLE, 'p-1', PartyCommandOutcome::ROLE_ADDED, context: ['step' => 'conversion'])->jsonSerialize(),
        );
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function invalid_outcome_provider(): iterable
    {
        yield 'an outcome Party does not give' => ['postponed', null];
        yield 'a refusal without a reason' => [PartyCommandOutcome::REFUSED, null];
        yield 'a reason without a refusal' => [PartyCommandOutcome::ROLE_ADDED, 'why'];
    }

    #[Test]
    #[DataProvider('invalid_outcome_provider')]
    public function an_outcome_party_could_not_give_is_refused(string $outcome, ?string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PartyCommandOutcome(PartyCommands::ADD_ROLE, 'p-1', $outcome, $reason);
    }

    /** Copied, as `$ref` resolves within one directory; they must not drift from the definitions of the public events. */
    #[Test]
    public function the_role_and_the_moment_are_those_of_party_s_public_events(): void
    {
        $distributed = json_decode((string) file_get_contents(self::SCHEMAS . 'party.distributed.definitions.json'), true, flags: \JSON_THROW_ON_ERROR)['$defs'];
        $public = json_decode((string) file_get_contents(ContractTest::SCHEMAS . 'party.definitions.json'), true, flags: \JSON_THROW_ON_ERROR)['$defs'];

        self::assertSame([$public['role'], $public['dateTime']], [$distributed['role'], $distributed['dateTime']]);
    }

    #[Test]
    public function schemas_reject_what_party_could_not_carry_out(): void
    {
        $person = self::SCHEMAS . 'party.register_person.json';
        $example = JsonSchemaContract::examples($person)[0];

        JsonSchemaContract::assertRejects($person, ['lastName' => ''] + $example);
        JsonSchemaContract::assertRejects($person, ['partyId' => 'client-7'] + $example);
        JsonSchemaContract::assertRejects($person, ['replyTo' => ['target' => []]] + $example);
    }
}
