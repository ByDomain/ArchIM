<?php

declare(strict_types=1);

namespace ArchIM\Testing\Kernel;

/**
 * A project root for a bundle's test kernel in the monorepo, where the packages look as an application installing them
 * sees them: Ecotone resolves the namespaces it scans through the root's `vendor/composer/autoload_psr4.php`, which in
 * the monorepo also maps every package's `tests/` (`autoload-dev`), so a kernel scanning `ArchIM\Party` would load the
 * handlers of Party's test fixtures. This root maps the same namespaces without the `tests/` directories and loads
 * classes through the monorepo's autoloader.
 */
final class InstalledPackagesRoot
{
    /**
     * @param string                      $vendor      the monorepo's `vendor` directory
     * @param string                      $directory   where to write the root, created if missing
     * @param array<string, list<string>> $application the application's own namespaces (prefix => directories), which
     *                                                 may be in a `tests/` directory
     *
     * @return string the project directory for the kernel
     */
    public static function in(string $vendor, string $directory, array $application = []): string
    {
        /** @var array<string, list<string>> $psr4 */
        $psr4 = require $vendor . '/composer/autoload_psr4.php';
        $withoutTests = array_filter(array_map(
            static fn(array $directories): array => array_values(array_filter($directories, static fn(string $path): bool => basename($path) !== 'tests')),
            $psr4,
        )) + $application;

        if (!is_dir($directory . '/vendor/composer') && !mkdir($directory . '/vendor/composer', 0o777, true) && !is_dir($directory . '/vendor/composer')) {
            throw new \RuntimeException(\sprintf('Cannot create %s', $directory));
        }
        file_put_contents($directory . '/vendor/autoload.php', '<?php return require ' . var_export($vendor . '/autoload.php', true) . ";\n");
        file_put_contents($directory . '/vendor/composer/autoload_psr4.php', '<?php return ' . var_export($withoutTests, true) . ";\n");
        file_put_contents($directory . '/vendor/composer/autoload_namespaces.php', "<?php return [];\n");

        return $directory;
    }
}
