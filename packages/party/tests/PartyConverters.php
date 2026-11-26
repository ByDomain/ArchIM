<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party;

use ByDomain\ArchIM\Party\Fixture\InMemoryPersonalDataKeys;
use ByDomain\ArchIM\Party\Infrastructure\PersonalData\PersonalDataKeys;

/**
 * Instances of every converter of the Party package, for Ecotone Lite tests: namespace scanning finds the converter
 * classes, but the container must provide their instances.
 */
final class PartyConverters
{
    /**
     * Converters that seal personal data get the given keys.
     *
     * @return list<object>
     */
    public static function all(PersonalDataKeys $keys = new InMemoryPersonalDataKeys()): array
    {
        $converters = [];
        foreach (glob(\dirname(__DIR__) . '/src/Infrastructure/Converter/*Converter{,s}.php', \GLOB_BRACE) ?: [] as $file) {
            $class = __NAMESPACE__ . '\\Infrastructure\\Converter\\' . basename($file, '.php');
            $converters[] = new \ReflectionClass($class)->getConstructor()?->getNumberOfParameters() ? new $class($keys) : new $class();
        }

        return $converters;
    }
}
