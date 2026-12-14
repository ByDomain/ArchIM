<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Http;

use ArchIM\Contract\Crm\CrmContract;
use cebe\openapi\Reader;
use cebe\openapi\spec\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The OpenAPI definition speaks of the content of entries as Catalog's public events do (`catalog.definitions.json`),
 * so that the two never tell a client different things.
 */
final class CrmApiDefinitionTest extends TestCase
{
    /** @return iterable<string, array{string, string}> a schema of the API and the definition of the events it repeats */
    public static function words(): iterable
    {
        yield 'kind' => ['Kind', 'kind'];
        yield 'word' => ['Word', 'word'];
    }

    #[Test]
    #[DataProvider('words')]
    public function a_word_is_read_as_the_public_events_carry_it(string $schema, string $definition): void
    {
        $api = self::schema($schema);
        $events = self::definitions()[$definition];

        self::assertSame([$events['pattern'], $events['maxLength']], [$api->pattern, $api->maxLength]);
    }

    #[Test]
    public function a_participant_and_a_legal_basis_are_read_as_the_public_events_carry_them(): void
    {
        $participant = self::definitions()['participants']['items'];
        $api = self::schema('Participant');
        $role = $api->properties['role'] ?? null;
        self::assertInstanceOf(Schema::class, $role);

        self::assertSame($participant['required'], $api->required);
        self::assertSame($participant['properties']['role']['enum'], $role->enum);
        self::assertSame(self::definitions()['legalBasis']['enum'], self::schema('LegalBasis')->enum);
        self::assertSame(self::definitions()['party']['format'], self::schema('Party')->format);
    }

    #[Test]
    public function money_is_read_as_the_public_events_carry_it(): void
    {
        $money = self::definitions()['money'];
        $api = self::schema('Money');
        $amount = $api->properties['amount'] ?? null;
        $currency = $api->properties['currencyCode'] ?? null;
        self::assertInstanceOf(Schema::class, $amount);
        self::assertInstanceOf(Schema::class, $currency);

        self::assertSame($money['required'], $api->required);
        self::assertSame([$money['properties']['amount']['pattern'], $money['properties']['currencyCode']['pattern']], [$amount->pattern, $currency->pattern]);
    }

    private static function schema(string $name): Schema
    {
        $schema = Reader::readFromYamlFile(CrmContract::OPENAPI)->components?->schemas[$name] ?? null;
        self::assertInstanceOf(Schema::class, $schema);

        return $schema;
    }

    /** @return array<string, array<string, mixed>> */
    private static function definitions(): array
    {
        return json_decode((string) file_get_contents(CrmContract::PUBLIC_EVENTS . 'crm.definitions.json'), true, flags: \JSON_THROW_ON_ERROR)['$defs'];
    }
}
