<?php

declare(strict_types=1);

namespace ArchIM\Party;

use ArchIM\Party\Infrastructure\PersonalData\PartyPersonalDataKeys;
use ArchIM\Party\Infrastructure\PersonalData\PersonalDataEraser;
use ArchIM\Party\Infrastructure\PublicEvent\PartyPublicEventTranslator;
use ArchIM\PersonalData\InMemoryPersonalDataKeys;
use ArchIM\PersonalData\PersonalDataKeys;

/**
 * What an in-memory Party test container needs: the module's converters and public event translator, and its classes
 * without the read side (`ReadModel/`, `Infrastructure/ReadModel/`), which needs PostgreSQL and is tested with it.
 */
final class PartyServices
{
    private const array READ_SIDE = ['ReadModel/', 'Infrastructure/ReadModel/'];

    /**
     * Converters, translator and the personal data keys (in memory unless given) with the eraser that forgets them.
     *
     * @return array<int|string, object>
     */
    public static function all(PersonalDataKeys $keys = new InMemoryPersonalDataKeys()): array
    {
        return [...PartyConverters::all($keys), new PartyPublicEventTranslator(), new PersonalDataEraser(), PartyPersonalDataKeys::SERVICE => $keys];
    }

    /** @return list<class-string> */
    public static function modelClasses(): array
    {
        $src = (string) realpath(\dirname(__DIR__) . '/src');
        $classes = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $relative = substr($file->getPathname(), \strlen($src) + 1);
            if ($file->getExtension() !== 'php' || array_any(self::READ_SIDE, static fn(string $prefix): bool => str_starts_with($relative, $prefix))) {
                continue;
            }
            $classes[] = __NAMESPACE__ . '\\' . str_replace('/', '\\', substr($relative, 0, -4));
        }
        sort($classes);

        return $classes;
    }
}
