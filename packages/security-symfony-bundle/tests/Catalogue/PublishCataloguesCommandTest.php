<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\Catalogue;

use ArchIM\Messaging\ModuleAddresses;
use ArchIM\SecuritySymfonyBundle\App\DemoCatalogue;
use ArchIM\SecuritySymfonyBundle\Ecotone\CatalogueSender;
use ArchIM\SecuritySymfonyBundle\Fixtures\RecordingCommandBus;
use ArchIM\SecuritySymfonyBundle\Fixtures\RecordingDistributedBus;
use ArchIM\Testing\JsonSchemaContract;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Messaging\Scheduling\Clock;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Tester\CommandTester;

final class PublishCataloguesCommandTest extends TestCase
{
    private const string SCHEMA = __DIR__ . '/../../../access-contract/schema/distributed/access.replace_permission_catalogue.json';

    #[Test]
    public function each_catalogue_goes_to_the_outbox_as_access_s_contract_says(): void
    {
        $bus = new RecordingCommandBus();
        $tester = new CommandTester(new PublishCataloguesCommand([new DemoCatalogue(), self::catalogue('other', [])], $bus, self::clockAt('2026-12-11T17:30:00.123456+01:00')));

        self::assertSame(0, $tester->execute([]));
        self::assertSame([CatalogueSender::SEND, CatalogueSender::SEND], array_column($bus->sent, 'routingKey'));
        $payload = $bus->sent[0]['command'];
        self::assertIsArray($payload);
        JsonSchemaContract::assertMatches(self::SCHEMA, $payload);
        self::assertSame([
            'module' => 'demo',
            'publishedAt' => '2026-12-11T16:30:00.123456+00:00',
            'permissions' => [
                ['permission' => 'demo.view', 'description' => 'See the items', 'defaultRoles' => ['viewer', 'editor', 'administrator'], 'resourceKinds' => ['item']],
                ['permission' => 'demo.change', 'description' => 'Change the items', 'defaultRoles' => ['editor', 'administrator'], 'resourceKinds' => []],
            ],
        ], $payload);
        $empty = $bus->sent[1]['command'];
        self::assertIsArray($empty);
        JsonSchemaContract::assertMatches(self::SCHEMA, $empty);
        self::assertSame('other', $empty['module']);
        self::assertStringContainsString('The catalogue of demo is in the outbox, forwarded to Access by ecotone:run security.catalogues.', $tester->getDisplay());
    }

    #[Test]
    public function the_outbox_forwards_a_catalogue_to_access_at_its_address(): void
    {
        $bus = new RecordingDistributedBus();
        $catalogue = PublishCataloguesCommand::command(new DemoCatalogue(), new \DateTimeImmutable('2026-12-11T16:30:00+00:00'));

        new CatalogueSender(new ModuleAddresses(['access' => 'iam']))->send($catalogue, $bus);

        self::assertCount(1, $bus->sentCommands);
        self::assertSame('iam', $bus->sentCommands[0]['service'], 'Access at the address the deployment names');
        self::assertSame(CatalogueSender::REPLACE_PERMISSION_CATALOGUE, $bus->sentCommands[0]['routingKey']);
        self::assertSame(MediaType::APPLICATION_JSON, $bus->sentCommands[0]['mediaType']);
        self::assertSame($catalogue, json_decode($bus->sentCommands[0]['payload'], true, flags: \JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function a_catalogue_holds_its_module_s_permissions_only(): void
    {
        $this->expectExceptionMessage('Permission demo.view is not of module other');

        PublishCataloguesCommand::command(self::catalogue('other', [new CataloguedPermission('demo.view', 'See')]), new \DateTimeImmutable());
    }

    #[Test]
    public function a_module_is_named_as_access_accepts_it(): void
    {
        foreach (['Demo', 'de mo', str_repeat('a', 65)] as $module) {
            try {
                PublishCataloguesCommand::command(self::catalogue($module, []), new \DateTimeImmutable());
                self::fail(\sprintf('Accepted: %s', $module));
            } catch (\InvalidArgumentException) {
            }
            JsonSchemaContract::assertRejects(self::SCHEMA, ['module' => $module, 'publishedAt' => '2026-12-11T16:30:00+00:00', 'permissions' => []]);
        }
        self::assertSame(str_repeat('a', 64), PublishCataloguesCommand::command(self::catalogue(str_repeat('a', 64), []), new \DateTimeImmutable())['module']);
    }

    #[Test]
    public function a_permission_is_catalogued_as_access_accepts_it(): void
    {
        $refused = [
            ['Demo.view', 'See', [], []],
            ['demo', 'See', [], []],
            ['demo.view', ' ', [], []],
            ['demo.view', str_repeat('a', 501), [], []],
            ['demo.view', 'See', ['owner'], []],
            ['demo.view', 'See', ['viewer', 'viewer'], []],
            ['demo.view', 'See', [], ['Item']],
            ['demo.view', 'See', [], ['item', 'item']],
            ['demo.' . str_repeat('a', 124), 'See', [], []],
            ['demo.view', 'See', [], [str_repeat('a', 65)]],
        ];
        foreach ($refused as [$permission, $description, $roles, $kinds]) {
            try {
                new CataloguedPermission($permission, $description, $roles, $kinds);
                self::fail(\sprintf('Accepted: %s', json_encode([$permission, $description, $roles, $kinds])));
            } catch (\InvalidArgumentException) {
            }
            JsonSchemaContract::assertRejects(self::SCHEMA, ['module' => 'demo', 'publishedAt' => '2026-12-11T16:30:00+00:00', 'permissions' => [
                ['permission' => $permission, 'description' => $description, 'defaultRoles' => $roles, 'resourceKinds' => $kinds],
            ]]);
        }
        self::assertSame('demo', new CataloguedPermission('demo.' . str_repeat('a', 123), str_repeat('a', 500), ['viewer'], ['item', 'shelf-row', str_repeat('a', 64)])->module());
    }

    /** @param list<CataloguedPermission> $permissions */
    private static function catalogue(string $module, array $permissions): PermissionCatalogue
    {
        return new readonly class ($module, $permissions) implements PermissionCatalogue {
            /** @param list<CataloguedPermission> $permissions */
            public function __construct(private string $module, private array $permissions) {}

            public function module(): string
            {
                return $this->module;
            }

            public function permissions(): array
            {
                return $this->permissions;
            }
        };
    }

    private static function clockAt(string $moment): Clock
    {
        return new Clock(new readonly class (new \DateTimeImmutable($moment)) implements ClockInterface {
            public function __construct(private \DateTimeImmutable $now) {}

            public function now(): \DateTimeImmutable
            {
                return $this->now;
            }
        });
    }
}
