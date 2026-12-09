<?php

declare(strict_types=1);

/*
 * Mutation testing of the library packages with Infection (ADR 0022). Run with `composer mutation` for every package,
 * or `composer mutation -- party product` for some; arguments after `--` that start with `-` go to Infection. CI runs
 * it nightly and on demand (.github/workflows/mutation.yml); it is not a gate.
 *
 * Infection is not a dependency of the monorepo (ADR 0015): its PHAR, at the pinned version, is downloaded once into
 * var/tools/ and checked against the pinned SHA-256 (the release's signature was verified when the hash was pinned).
 * Each package runs on its own PHPUnit configuration, so the integration group is excluded, with a configuration
 * written to var/infection/<package>/; the reports stay there. A package is mutated where its tests cover it: code
 * reached only by integration tests (DBAL adapters) is not mutated. A coverage driver is needed (pcov).
 *
 * The exit code is not the score: it fails only when Infection could not run. Surviving mutants are read in the
 * reports and handled by judgement (testing-guidelines.md, "Mutation testing").
 */
const INFECTION_VERSION = '0.35.15';
const INFECTION_SHA256 = '3332e52a23bacbd8dccb1311d148d7ff588e41dd59ca1a53d0a251e22812ee18';

function fail(string $message): never
{
    fwrite(\STDERR, $message . "\n");
    exit(1);
}

function write(string $file, string $contents): void
{
    if (!is_dir(\dirname($file)) && !@mkdir(\dirname($file), recursive: true) && !is_dir(\dirname($file))) {
        fail('Cannot create ' . \dirname($file));
    }
    if (@file_put_contents($file, $contents) === false) {
        fail("Cannot write {$file}");
    }
}

$root = __DIR__;
$phar = "{$root}/var/tools/infection-" . INFECTION_VERSION . '.phar';
if (!is_file($phar) || hash_file('sha256', $phar) !== INFECTION_SHA256) {
    $url = 'https://github.com/infection/infection/releases/download/' . INFECTION_VERSION . '/infection.phar';
    echo 'Downloading Infection ' . INFECTION_VERSION . "\n";
    $downloaded = @file_get_contents($url);
    if ($downloaded === false) {
        fail("Cannot download the Infection PHAR from {$url}");
    }
    if (hash('sha256', $downloaded) !== INFECTION_SHA256) {
        fail("The Infection PHAR from {$url} does not match the pinned SHA-256.");
    }
    write($phar, $downloaded);
}

$arguments = array_slice($argv, 1);
$options = array_values(array_filter($arguments, static fn(string $argument): bool => str_starts_with($argument, '-')));
$named = array_values(array_diff($arguments, $options));

// a library package with its own tests; contract packages and runtime packages are left out
$packages = [];
foreach (glob("{$root}/packages/*/phpunit.xml.dist") ?: [] as $configuration) {
    $package = basename(\dirname($configuration));
    if (is_dir("{$root}/packages/{$package}/src") && !str_ends_with($package, '-app')) {
        $packages[] = $package;
    }
}
if ($named !== []) {
    $unknown = array_diff($named, $packages);
    if ($unknown !== []) {
        fail('Not a package with tests: ' . implode(', ', $unknown));
    }
    $packages = $named;
}

$results = [];
$failed = [];
foreach ($packages as $package) {
    $reports = "{$root}/var/infection/{$package}";
    $configuration = "{$reports}/infection.json5";
    @unlink("{$reports}/summary.json"); // a summary left by an earlier run never stands for this one
    write($configuration, json_encode([
        'source' => ['directories' => ["{$root}/packages/{$package}/src"]],
        'phpUnit' => ['configDir' => "{$root}/packages/{$package}", 'customPath' => "{$root}/bin/phpunit"],
        'tmpDir' => "{$reports}/tmp",
        'logs' => ['text' => "{$reports}/infection.log", 'html' => "{$reports}/infection.html", 'summaryJson' => "{$reports}/summary.json"],
        'mutators' => ['@default' => true],
        // a bundle's test boots a kernel compiling its own container: its covering tests run longer than Infection's
        // default of 10 seconds, after which a mutant is skipped instead of tested
        ...(str_ends_with($package, '-symfony-bundle') ? ['timeout' => 60] : []),
    ], \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES));

    echo "\narchim/{$package}\n";
    passthru(\sprintf(
        '%s -d memory_limit=2G %s --configuration=%s --threads=max --only-covering-test-cases --no-progress --show-mutations=0 %s',
        escapeshellarg(\PHP_BINARY),
        escapeshellarg($phar),
        escapeshellarg($configuration),
        implode(' ', array_map(escapeshellarg(...), $options)),
    ), $code);
    if ($code !== 0 || !is_file("{$reports}/summary.json")) {
        $failed[] = $package;
        continue;
    }
    $results[$package] = json_decode((string) file_get_contents("{$reports}/summary.json"), true, flags: \JSON_THROW_ON_ERROR)['stats'];
}

$table = "| Package | Mutants | Killed | Escaped | Timed out | Covered code MSI |\n|---|---:|---:|---:|---:|---:|\n";
foreach ($results as $package => $stats) {
    $table .= \sprintf(
        "| archim/%s | %d | %d | %d | %d | %s%% |\n",
        $package,
        $stats['totalMutantsCount'],
        $stats['killedCount'],
        $stats['escapedCount'],
        $stats['timeOutCount'],
        $stats['coveredCodeMsi'],
    );
}
echo "\n{$table}";
if (($summary = getenv('GITHUB_STEP_SUMMARY')) !== false && $summary !== '') {
    file_put_contents($summary, "## Mutation testing\n\n{$table}\nReports: the `mutation-reports` artifact.\n", \FILE_APPEND);
}

if ($failed !== []) {
    fail('Infection did not run for: ' . implode(', ', $failed));
}
