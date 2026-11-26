<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Product's boundary as seen from the other packages of the monorepo (their `src/` and `tests/`): another module may use
 * only Product's published language (commands, gateways, identifiers, public events) and may subscribe only to Product's
 * public events. Anything else (aggregates, private events, read models, infrastructure) is Product's own and may change
 * without notice. Product's runtime package (`product-app`), which wires Product's infrastructure, is exempt.
 */
final class ArchitectureTest extends TestCase
{
    private const string PACKAGES = __DIR__ . '/../..';

    /** A reference to the Product namespace that does not go into `PublishedLanguage\`, group and alias imports included. */
    private const string INTERNAL_REFERENCE = '/ByDomain\\\\ArchIM\\\\Product(?!\\\\PublishedLanguage\\\\)(?!\w)[\w\\\\{]*/';

    /** A subscription by name to a Product event that is not a public one, by the named or the first positional argument. */
    private const string PRIVATE_SUBSCRIPTION = '/(?:listenTo:\s*|EventHandler\(\s*)[\'"]product\.[^\'"]*[\'"]/';

    #[Test]
    public function other_packages_use_only_the_published_language_of_product(): void
    {
        self::assertSame([], $this->violations(self::INTERNAL_REFERENCE), 'Product internals used outside Product');
    }

    #[Test]
    public function other_packages_subscribe_only_to_public_events_of_product(): void
    {
        self::assertSame([], $this->violations(self::PRIVATE_SUBSCRIPTION), 'Private events of Product subscribed to outside Product');
    }

    #[Test]
    #[DataProvider('references_provider')]
    public function the_rules_recognise_internals_and_let_the_published_language_through(string $pattern, string $code, bool $violation): void
    {
        self::assertSame($violation ? 1 : 0, preg_match($pattern, $code));
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function references_provider(): iterable
    {
        yield 'private event' => [self::INTERNAL_REFERENCE, 'use ByDomain\ArchIM\Product\Event\VersionPublished;', true];
        yield 'read model' => [self::INTERNAL_REFERENCE, 'use ByDomain\ArchIM\Product\ReadModel\ProductQueriesGateway;', true];
        yield 'group import' => [self::INTERNAL_REFERENCE, 'use ByDomain\ArchIM\Product\{ProductDefinition, ProductType};', true];
        yield 'namespace alias' => [self::INTERNAL_REFERENCE, 'use ByDomain\ArchIM\Product as P;', true];
        yield 'published language' => [self::INTERNAL_REFERENCE, 'use ByDomain\ArchIM\Product\PublishedLanguage\PublicEvent\ProductTypeVersionPublished;', false];
        yield 'published language group' => [self::INTERNAL_REFERENCE, 'use ByDomain\ArchIM\Product\PublishedLanguage\{ProductDefinitionGateway, FeatureValuesValidator};', false];
        yield 'another namespace' => [self::INTERNAL_REFERENCE, 'use ByDomain\ArchIM\ProductApp\Kernel;', false];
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
