<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Party's boundary as seen from the other packages of the monorepo (their `src/` and `tests/`): another module may
 * subscribe only to Party's public events, never to one of its private event names. A subscription by name is a string,
 * which `phparkitect.php` cannot see; the rules on classes another package may use are there. Party's runtime package
 * (`party-app`) is exempt.
 */
final class ArchitectureTest extends TestCase
{
    private const string PACKAGES = __DIR__ . '/../..';


    /** A subscription by name to a Party event that is not a public one, by the named or the first positional argument. */
    private const string PRIVATE_SUBSCRIPTION = '/(?:listenTo:\s*|EventHandler\(\s*)[\'"]party\.[^\'"]*[\'"]/';

    #[Test]
    public function other_packages_subscribe_only_to_public_events_of_party(): void
    {
        self::assertSame([], $this->violations(self::PRIVATE_SUBSCRIPTION), 'Private events of Party subscribed to outside Party');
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
