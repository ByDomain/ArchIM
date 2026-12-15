<?php

declare(strict_types=1);

$finder = PhpCsFixer\Finder::create()
    // and, in the repository's root, the examples of deployments (ADR 0028) and the demo (ADR 0019)
    ->in([__DIR__ . '/packages', ...glob(__DIR__ . '/*-example', \GLOB_ONLYDIR) ?: [], __DIR__ . '/demo-app'])
    // what a runtime package's kernel writes when it runs
    ->exclude('var')
    ->notPath('#(^|/)config/reference\.php$#')
    ->name('*.php')
    ->append([__DIR__ . '/phparkitect.php', __DIR__ . '/composer-dependency-analyser.php', __DIR__ . '/mutation-testing.php']);

return new PhpCsFixer\Config()
    ->setRiskyAllowed(true)
    ->setRules([
        '@PER-CS' => true,
        'declare_strict_types' => true,
        'no_unused_imports' => true,
        'ordered_imports' => ['imports_order' => ['class', 'function', 'const'], 'sort_algorithm' => 'alpha'],
    ])
    ->setFinder($finder);
