<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\Ecotone;

use Ecotone\Modelling\Attribute\EventHandler;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AccessEventsContractTest extends TestCase
{
    public const string PUBLIC_EVENTS = __DIR__ . '/../../../access-contract/schema/public-event/';

    /** A public event Access adds is one the kernel's projection must decide about. */
    #[Test]
    public function it_listens_to_every_public_event_of_access(): void
    {
        $schemas = array_map(static fn(string $file): string => basename($file, '.json'), glob(self::PUBLIC_EVENTS . 'public.access.*.json') ?: []);
        $listened = [];
        foreach (new \ReflectionClass(AccessEvents::class)->getMethods() as $method) {
            foreach ($method->getAttributes(EventHandler::class) as $attribute) {
                $listened[] = $attribute->newInstance()->getListenTo();
            }
        }
        sort($schemas);
        sort($listened);

        self::assertNotSame([], $schemas);
        self::assertSame($schemas, $listened);
    }
}
