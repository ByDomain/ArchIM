<?php

declare(strict_types=1);

use Symplify\MonorepoBuilder\ComposerJsonManipulator\ValueObject\ComposerJsonSection;
use Symplify\MonorepoBuilder\Config\MBConfig;

return static function (MBConfig $mbConfig): void {
    // and the examples of deployments (ADR 0028), in the repository's root
    $mbConfig->packageDirectories([__DIR__ . '/packages', ...glob(__DIR__ . '/*-example', \GLOB_ONLYDIR) ?: []]);
    // runtime packages are applications with locks of their own, outside the libraries' tooling (ADR 0016)
    $mbConfig->packageDirectoriesExcludes(array_map(basename(...), glob(__DIR__ . '/packages/*-app', \GLOB_ONLYDIR) ?: []));
    $mbConfig->defaultBranch('master');
    $mbConfig->dataToAppend([
        ComposerJsonSection::REQUIRE => [
            "beberlei/assert" => "^3.3.2",
        ],
        ComposerJsonSection::REQUIRE_DEV => [
            "friendsofphp/php-cs-fixer" => "^3.95",
            "php-coveralls/php-coveralls" => "^2.9",
            "phparkitect/phparkitect" => "^1.3",
            "phpstan/phpstan" => "^2.2",
            "phpunit/phpunit" => "^13.0",
            "shipmonk/composer-dependency-analyser" => "^1.8",
            "symplify/monorepo-builder" => "12.7.*",
        ],
    ]);
};
