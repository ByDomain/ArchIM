<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party;

/**
 * Instances of every converter of the Party package, for Ecotone Lite tests: namespace scanning finds the converter
 * classes, but the container must provide their instances.
 */
final class PartyConverters
{
    /** @return list<object> */
    public static function all(): array
    {
        $converters = [];
        foreach (glob(\dirname(__DIR__) . '/src/Infrastructure/Converter/*Converter.php') ?: [] as $file) {
            $class = __NAMESPACE__ . '\\Infrastructure\\Converter\\' . basename($file, '.php');
            $converters[] = new $class();
        }

        return $converters;
    }
}
