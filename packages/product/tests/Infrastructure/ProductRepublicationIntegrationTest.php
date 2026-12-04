<?php

declare(strict_types=1);

namespace ArchIM\Product\Infrastructure;

use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Messaging\Republication\RepublicationGateway;
use ArchIM\Messaging\Republication\RepublishPublicEvents;
use ArchIM\Product\Event\DraftDefined;
use ArchIM\Product\Event\VersionPublished;
use ArchIM\Product\Fixtures\Definitions;
use ArchIM\Product\ProductDefinition;
use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\PublishedLanguage\Command\AddProductRelationship;
use ArchIM\Product\PublishedLanguage\Command\DefineDraft;
use ArchIM\Product\PublishedLanguage\Command\PublishVersion;
use ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use ArchIM\Product\PublishedLanguage\ProductRelationshipGateway;
use ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ArchIM\Product\PublishedLanguage\RepublishablePublicEvents;
use ArchIM\Product\Relationship\ProductRelationshipType;
use ArchIM\Quantity\Quantity;
use ArchIM\Quantity\Unit;
use ArchIM\Validity;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ADR 0010 for Product on real PostgreSQL: Product's history comes out with the payloads and ids of its live
 * publication, addressed to the consumer (Catalog). Product consumes no other module's events, so nothing is
 * re-published to it. Sending over RabbitMQ is covered by Messaging's `RepublicationIntegrationTest`.
 */
#[Group('integration')]
final class ProductRepublicationIntegrationTest extends TestCase
{
    private const string AT = '2026-11-10T09:00:00+00:00';
    private const string PUBLISHED_FROM = '2026-12-01T00:00:00+00:00';

    protected function setUp(): void
    {
        ProductDatabase::requireDatabase($this);
        ProductDatabase::clearChannel(OutboxConfig::CHANNEL);
        ProductDatabase::clearChannel(OutboxConfig::REPUBLICATION);
    }

    protected function tearDown(): void
    {
        ProductDatabase::clearChannel(OutboxConfig::REPUBLICATION);
    }

    #[Test]
    public function product_s_history_comes_out_as_it_was_published(): void
    {
        $ecotone = ProductDatabase::bootstrap();
        [$pen, $refill] = [self::published($ecotone), self::published($ecotone)];
        $relationship = ProductRelationshipId::random();
        $ecotone->getGateway(ProductRelationshipGateway::class)->add(new AddProductRelationship($relationship, $pen, ProductRelationshipType::CONSISTS_OF, $refill, self::date(self::AT), Quantity::of(1, Unit::pieces()), Validity::from(self::date(self::PUBLISHED_FROM))));
        $ours = [(string) $pen, (string) $refill, (string) $relationship];
        $live = $this->of($ours, ProductDatabase::waitingIn(OutboxConfig::CHANNEL));

        $ecotone->getGateway(RepublicationGateway::class)->republish(new RepublishPublicEvents('catalog', RepublishablePublicEvents::PUBLIC_EVENTS));
        $republished = $this->of($ours, ProductDatabase::waitingIn(OutboxConfig::REPUBLICATION));

        self::assertCount(3, $live, 'two published versions and a relationship');
        self::assertSame(['catalog'], array_values(array_unique(array_column($republished, 'consumer'))), 'addressed to the consumer');
        self::assertSame(self::byEventId($live), self::byEventId($republished), 'the live publication, by event id, payload and moment of the fact');
        self::assertSame([DraftDefined::NAME, VersionPublished::NAME], ProductDatabase::storedEventNames(ProductDefinition::STREAM, (string) $pen), 'stored under their names, never their classes');
    }

    /**
     * @param list<string> $ids
     * @param list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}> $messages
     *
     * @return list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}>
     */
    private function of(array $ids, array $messages): array
    {
        return array_values(array_filter($messages, static fn(array $message): bool => \in_array($message['payload']['id'], $ids, true)));
    }

    /**
     * @param list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}> $messages
     *
     * @return array<string, array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>}>
     */
    private static function byEventId(array $messages): array
    {
        $byId = [];
        foreach ($messages as $message) {
            unset($message['consumer']);
            $byId[$message['eventId']] = $message;
        }
        ksort($byId);

        return $byId;
    }

    private static function published(FlowTestSupport $ecotone): ProductIdentifier
    {
        $definition = Definitions::pen();
        $ecotone->getGateway(ProductDefinitionGateway::class)->defineDraft(new DefineDraft($definition, self::date(self::AT)));
        $ecotone->getGateway(ProductDefinitionGateway::class)->publishVersion(new PublishVersion($definition->id(), self::date(self::PUBLISHED_FROM), self::date(self::AT)));

        return $definition->id();
    }

    private static function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
