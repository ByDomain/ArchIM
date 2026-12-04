<?php

declare(strict_types=1);

namespace ArchIM\Product;

use Ecotone\Modelling\Attribute\EventHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Product's boundary as seen from the other packages of the monorepo (their `src/` and `tests/`): another module may
 * subscribe only to Product's public events, never to one of its private event names. A subscription by name is a string,
 * which `phparkitect.php` cannot see; the rules on classes another package may use are there. Product's runtime package
 * (`product-app`) is exempt.
 *
 * Inside Product: no handler of another module's public event, as Product has no upstream (ADR 0021).
 */
final class ArchitectureTest extends TestCase
{
    private const string PACKAGES = __DIR__ . '/../..';


    /** A subscription by name to a Product event that is not a public one, by the named or the first positional argument. */
    private const string PRIVATE_SUBSCRIPTION = '/(?:listenTo:\s*|EventHandler\(\s*)[\'"]product\.[^\'"]*[\'"]/';

    #[Test]
    public function other_packages_subscribe_only_to_public_events_of_product(): void
    {
        self::assertSame([], $this->violations(self::PRIVATE_SUBSCRIPTION), 'Private events of Product subscribed to outside Product');
    }

    /** Product is a generic upstream with no upstream of its own (ADR 0021): it follows no other module's public event. */
    #[Test]
    public function product_follows_no_other_module_s_public_events(): void
    {
        $handlers = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../src', \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $class = __NAMESPACE__ . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), \strlen(__DIR__ . '/../src')));
            if (!class_exists($class)) {
                continue;
            }
            foreach (self::foreignEventHandlers(new \ReflectionClass($class)) as $method) {
                $handlers[] = $class . '::' . $method->getName();
            }
        }

        self::assertSame([], $handlers);
    }

    #[Test]
    public function the_rule_recognises_a_handler_of_another_module_s_public_event(): void
    {
        $fixture = new class {
            #[EventHandler(listenTo: 'public.party.person_registered', endpointId: 'fixture.foreign')]
            public function foreign(array $payload): void {}

            #[EventHandler(listenTo: 'public.product.product_type_withdrawn', endpointId: 'fixture.own')]
            public function own(array $payload): void {}

            #[EventHandler(listenTo: 'product.version_published', endpointId: 'fixture.private')]
            public function private(array $payload): void {}
        };

        self::assertSame(['foreign'], array_map(static fn(\ReflectionMethod $method): string => $method->getName(), self::foreignEventHandlers(new \ReflectionObject($fixture))));
    }

    /** @return list<\ReflectionMethod> handlers subscribed to a public event of another module */
    private static function foreignEventHandlers(\ReflectionClass $class): array
    {
        $handlers = [];
        foreach ($class->getMethods() as $method) {
            foreach ($method->getAttributes(EventHandler::class) as $attribute) {
                $listenTo = $attribute->newInstance()->getListenTo();
                if (str_starts_with($listenTo, 'public.') && !str_starts_with($listenTo, 'public.product.')) {
                    $handlers[] = $method;
                }
            }
        }

        return $handlers;
    }

    #[Test]
    #[DataProvider('references_provider')]
    public function the_rule_recognises_subscriptions_to_private_names(string $pattern, string $code, bool $violation): void
    {
        self::assertSame($violation ? 1 : 0, preg_match($pattern, $code));
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function references_provider(): iterable
    {
        yield 'private name' => [self::PRIVATE_SUBSCRIPTION, "#[EventHandler(listenTo: 'product.version_published')]", true];
        yield 'private name, positional' => [self::PRIVATE_SUBSCRIPTION, "#[EventHandler('product.version_published')]", true];
        yield 'public name, positional' => [self::PRIVATE_SUBSCRIPTION, "#[EventHandler('public.product.product_type_version_published')]", false];
        yield 'public name' => [self::PRIVATE_SUBSCRIPTION, "#[EventHandler(listenTo: 'public.product.product_type_version_published')]", false];
    }

    /** @return list<string> "package/dir/file: match" for every match of the pattern outside Product */
    private function violations(string $pattern): array
    {
        $violations = [];
        foreach (glob(self::PACKAGES . '/*/{src,tests}', \GLOB_ONLYDIR | \GLOB_BRACE) ?: [] as $directory) {
            if (\in_array(basename(\dirname($directory)), ['product', 'product-app'], true)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                preg_match_all($pattern, (string) file_get_contents($file->getPathname()), $matches);
                foreach (array_unique($matches[0]) as $match) {
                    $violations[] = basename(\dirname($directory)) . '/' . basename($directory) . '/' . $file->getFilename() . ': ' . $match;
                }
            }
        }

        return $violations;
    }
}
