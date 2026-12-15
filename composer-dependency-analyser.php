<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/*
 * Every package declares in its composer.json each library its code and tests use directly; one its code uses is in
 * `require`, never only in `require-dev` (ADR 0015). Run with `composer dependencies`; CI runs it on every change.
 *
 * Run directly, this file checks every package in packages/, and every example of a deployment in the root (ADR 0028),
 * with composer-dependency-analyser, on the root vendor/.
 * The analyser reads it back as its configuration, for the package named in ARCHIM_PACKAGE.
 *
 * In the monorepo the root composer.json replaces the archim/* packages, so they are not in vendor/ and the analyser
 * sees none of their uses: their declarations are not reported as unused, and phparkitect.php checks that a package
 * declares every archim/* package it uses.
 *
 * A runtime package (packages/*-app, `"type": "project"`) is checked on its own vendor/, installed from its lock with
 * `composer install -d packages/<name>-app` (ADR 0016).
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $failed = [];
    // and the examples of deployments (ADR 0028), which live in the repository's root
    foreach ([...glob(__DIR__ . '/packages/*/composer.json') ?: [], ...glob(__DIR__ . '/*-example/composer.json') ?: [], __DIR__ . '/demo-app/composer.json'] as $file) {
        $package = \dirname($file);
        $composer = json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
        if (array_diff(array_keys([...$composer['require'] ?? [], ...$composer['require-dev'] ?? []]), ['php']) === []) {
            continue; // a contract package: no dependencies, nothing to check
        }
        if (($composer['type'] ?? 'library') === 'project') {
            if (!is_file($package . '/vendor/autoload.php')) {
                fwrite(\STDERR, \sprintf("\n%s is not installed: composer install -d %s\n", $composer['name'], $package));
                $failed[] = $composer['name'];

                continue;
            }
        } else {
            // the package's own composer.json, with the root vendor/, however deep the package is
            $composer['config']['vendor-dir'] = str_repeat('../', substr_count(substr($package, \strlen(__DIR__)), '/')) . 'vendor';
        }
        $analysed = $package . '/.composer-dependency-analyser.json';
        file_put_contents($analysed, json_encode($composer, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));

        echo "\n{$composer['name']}\n";
        passthru(\sprintf(
            'ARCHIM_PACKAGE=%s %s %s --composer-json %s --config %s',
            escapeshellarg($package),
            escapeshellarg(\PHP_BINARY),
            escapeshellarg(__DIR__ . '/bin/composer-dependency-analyser'),
            escapeshellarg($analysed),
            escapeshellarg(__FILE__),
        ), $code);
        unlink($analysed);
        if ($code !== 0) {
            $failed[] = $composer['name'];
        }
    }

    if ($failed !== []) {
        fwrite(\STDERR, "\nUndeclared or misplaced dependencies in: " . implode(', ', $failed) . "\n");
        exit(1);
    }

    exit(0);
}

$composer = json_decode((string) file_get_contents(getenv('ARCHIM_PACKAGE') . '/composer.json'), true, flags: \JSON_THROW_ON_ERROR);
$archim = array_values(array_filter(
    array_keys([...$composer['require'] ?? [], ...$composer['require-dev'] ?? []]),
    static fn(string $name): bool => str_starts_with($name, 'archim/'),
));

$config = new Configuration();
$config->enableAnalysisOfUnusedDevDependencies();

// A bundle's or an application's configuration and an application's front controller are code the kernel or the web
// server loads, outside the package's autoload.
foreach (['config', 'public'] as $directory) {
    if (is_dir(getenv('ARCHIM_PACKAGE') . '/' . $directory)) {
        $config->addPathToScan(getenv('ARCHIM_PACKAGE') . '/' . $directory, isDev: false);
    }
}

// A runtime package's front controllers load Symfony Runtime's autoloader, which its Composer plugin generates.
if (($composer['type'] ?? 'library') === 'project') {
    $config->ignoreErrorsOnPackage('symfony/runtime', [ErrorType::UNUSED_DEPENDENCY]);
}

// The demo (ADR 0019) has a vendor/ and tools of its own: its bin/console, outside the scanned code, runs Symfony's
// console, PHPStan analyses it, FrameworkBundle gives the kernel's clock and HTTP client only with symfony/clock and
// symfony/http-client installed (its code uses their contracts; its tests their mocks), and the CSRF tokens its
// sign-out form carries only with symfony/security-csrf.
if ($composer['name'] === 'archim/demo-app') {
    $config->ignoreErrorsOnPackages(['symfony/console', 'phpstan/phpstan', 'symfony/security-csrf'], [ErrorType::UNUSED_DEPENDENCY]);
    $config->ignoreErrorsOnPackages(['symfony/clock', 'symfony/http-client'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV]);
}

// The `oidc` token handler an application's firewall configures validates the tokens with web-token and finds the
// issuer's keys over HTTP (discovery): Symfony Security only suggests both, so the application requires them.
if (($composer['type'] ?? 'library') === 'project' && isset($composer['require']['web-token/jwt-library'])) {
    $config->ignoreErrorsOnPackages(['symfony/http-client', 'web-token/jwt-library'], [ErrorType::UNUSED_DEPENDENCY]);
}

// The test issuer of archim/testing makes its keys with web-token, which calls OpenSSL but only suggests the
// extension: archim/testing declares it, so that a consumer without it fails at install, not at the first token.
if ($composer['name'] === 'archim/testing') {
    $config->ignoreErrorsOnExtension('ext-openssl', [ErrorType::UNUSED_DEPENDENCY]);
}

// A runtime package's vendor/ holds the archim/* packages it requires, so their uses are seen like any other.
return $archim === [] || ($composer['type'] ?? 'library') === 'project' ? $config : $config->ignoreErrorsOnPackages($archim, [ErrorType::UNUSED_DEPENDENCY]);
