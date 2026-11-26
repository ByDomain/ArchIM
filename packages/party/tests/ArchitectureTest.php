<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Party's boundary as seen from the other packages of the monorepo (their `src/` and `tests/`): another module may use
 * only Party's published language (commands, gateways, identifiers, public events) and may subscribe only to Party's
 * public events. Anything else (aggregates, private events, read models, infrastructure) is Party's own and may change
 * without notice. Party's runtime package (`party-app`), which wires Party's infrastructure, is exempt.
 */
final class ArchitectureTest extends TestCase
{
    private const string PACKAGES = __DIR__ . '/../..';

    /** A reference to the Party namespace that does not go into `PublishedLanguage\`, group and alias imports included. */
    private const string INTERNAL_REFERENCE = '/ByDomain\\\\ArchIM\\\\Party(?!\\\\PublishedLanguage\\\\)(?!\w)[\w\\\\{]*/';

    /** A subscription by name to a Party event that is not a public one, by the named or the first positional argument. */
    private const string PRIVATE_SUBSCRIPTION = '/(?:listenTo:\s*|EventHandler\(\s*)[\'"]party\.[^\'"]*[\'"]/';

    #[Test]
    public function other_packages_use_only_the_published_language_of_party(): void
    {
        self::assertSame([], $this->violations(self::INTERNAL_REFERENCE), 'Party internals used outside Party');
    }

    #[Test]
    public function other_packages_subscribe_only_to_public_events_of_party(): void
    {
        self::assertSame([], $this->violations(self::PRIVATE_SUBSCRIPTION), 'Private events of Party subscribed to outside Party');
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
        yield 'private event' => [self::INTERNAL_REFERENCE, 'use ByDomain\ArchIM\Party\Event\PersonRegistered;', true];
        yield 'read model' => [self::INTERNAL_REFERENCE, 'use ByDomain\ArchIM\Party\ReadModel\PartyQueriesGateway;', true];
        yield 'group import' => [self::INTERNAL_REFERENCE, 'use ByDomain\ArchIM\Party\{Person, Party};', true];
        yield 'namespace alias' => [self::INTERNAL_REFERENCE, 'use ByDomain\ArchIM\Party as P;', true];
        yield 'published language' => [self::INTERNAL_REFERENCE, 'use ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent\PersonRegistered;', false];
        yield 'published language group' => [self::INTERNAL_REFERENCE, 'use ByDomain\ArchIM\Party\PublishedLanguage\{PartyId, PersonGateway};', false];
        yield 'another namespace' => [self::INTERNAL_REFERENCE, 'use ByDomain\ArchIM\PartyApp\Kernel;', false];
        yield 'private name' => [self::PRIVATE_SUBSCRIPTION, "#[EventHandler(listenTo: 'party.person_registered')]", true];
        yield 'private name, positional' => [self::PRIVATE_SUBSCRIPTION, "#[EventHandler('party.person_registered')]", true];
        yield 'public name, positional' => [self::PRIVATE_SUBSCRIPTION, "#[EventHandler('public.party.person_registered')]", false];
        yield 'public name' => [self::PRIVATE_SUBSCRIPTION, "#[EventHandler(listenTo: 'public.party.person_registered')]", false];
    }

    /** @return list<string> "package/dir/file: match" for every match of the pattern outside Party */
    private function violations(string $pattern): array
    {
        $violations = [];
        foreach (glob(self::PACKAGES . '/*/{src,tests}', \GLOB_ONLYDIR | \GLOB_BRACE) ?: [] as $directory) {
            if (\in_array(basename(\dirname($directory)), ['party', 'party-app'], true)) {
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
