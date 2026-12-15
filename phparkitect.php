<?php

declare(strict_types=1);

use ArchIM\Messaging\PublicEvent;
use Arkitect\ClassSet;
use Arkitect\CLI\Config;
use Arkitect\Expression\ForClasses\DependsOnlyOnTheseNamespaces;
use Arkitect\Expression\ForClasses\HaveAttribute;
use Arkitect\Expression\ForClasses\HaveNameMatching;
use Arkitect\Expression\ForClasses\Implement;
use Arkitect\Expression\ForClasses\IsInterface;
use Arkitect\Expression\ForClasses\IsNotInterface;
use Arkitect\Expression\ForClasses\NotDependsOnTheseNamespaces;
use Arkitect\Expression\ForClasses\NotHaveAttribute;
use Arkitect\Expression\ForClasses\NotImplement;
use Arkitect\Expression\ForClasses\ResideInOneOfTheseNamespaces;
use Arkitect\Rules\DSL\ArchRule;
use Arkitect\Rules\Rule;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Modelling\Attribute\NamedEvent;

/*
 * Boundaries of the ArchIM packages (docs/knowledge-base/engineering/module-conventions.md). Run with
 * `composer phparkitect`; CI runs it on every change.
 *
 * - A module (Party, Ordering, Product, Product attribution, Catalog, CRM) never uses another module in its library code:
 *   across deployments modules know each other only through HTTP and public events. Its tests may use another module's contract package
 *   (`packages/<module>-contract`, ADR 0013), and nothing else of that module.
 * - No library code uses a contract package: only tests read the schemas. A contract package uses nothing.
 * - A module's runtime package (`<Module>App`, packages/<module>-app) wires its own module and Messaging; it never
 *   uses another module.
 * - A module's bundle (`<Module>SymfonyBundle`, packages/<module>-symfony-bundle) wires its own module, Messaging and
 *   the shared bundles, never another module; a shared bundle (`RuntimeSymfonyBundle`, `SecuritySymfonyBundle`) uses
 *   no module and no module's bundle (ADR 0024). A new shared bundle is added to $sharedBundles.
 * - A provider adapter of Access (`AccessKeycloak`, packages/access-keycloak) implements Access's provider directory:
 *   it uses Access and no other module, and no module uses it; an app picks it by configuration (ADR 0017).
 * - Messaging uses no module, and the shared kernel (packages/common, selected by directory) uses neither a module nor
 *   Messaging; nor do their tests.
 * - The test helpers (packages/testing) use only the shared kernel, and no library code uses them.
 * - A package uses another archim/* package only if its composer.json declares it: in `require` for its code, in
 *   `require` or `require-dev` for its tests. composer-dependency-analyser checks the other libraries, but cannot see
 *   archim/* packages in the monorepo, where the root composer.json replaces them.
 * - A module's published language and read side never reach into its private events or infrastructure.
 * - Private events are named (#[NamedEvent]) and live in the module's Event namespace; public events live in its
 *   PublishedLanguage\PublicEvent namespace, implement PublicEvent and are never stored.
 * - Every gateway runs in a database transaction.
 * - The demo (`DemoApp`, demo-app in the repository's root) uses no archim/* package: it calls the modules' public
 *   HTTP APIs only (ADR 0019).
 *
 * What a namespace rule cannot express stays in each module's PublishedLanguageBoundaryTest and ArchitectureTest
 * (public names, aggregates never applying public events, every #[BusinessMethod] interface in a transaction,
 * subscriptions by name).
 *
 * A new module is added to $modules, with the namespaces its published language must not reach.
 */
return static function (Config $config): void {
    $modules = [
        'Access' => ['Event', 'Infrastructure'],
        'Party' => ['Event', 'Infrastructure'],
        'Ordering' => ['Event', 'Infrastructure', 'Fulfillment', 'RoleValidation'],
        'Product' => ['Event', 'Infrastructure'],
        'ProductAttribution' => ['Event', 'Infrastructure'],
        'Catalog' => ['Event', 'Infrastructure'],
        'Crm' => ['Event', 'Infrastructure'],
    ];
    $providerAdapters = ['AccessKeycloak'];
    $sharedBundles = ['RuntimeSymfonyBundle', 'SecuritySymfonyBundle'];
    $namespace = static fn(string $name): string => 'ArchIM\\' . $name;
    $moduleNamespaces = array_map($namespace, array_keys($modules));

    $library = ClassSet::fromDir(...glob(__DIR__ . '/packages/*/src', \GLOB_ONLYDIR) ?: []);
    // the examples of deployments (ADR 0028) live in the repository's root, outside packages/, and are tests only
    $tests = ClassSet::fromDir(...[...glob(__DIR__ . '/packages/*/tests', \GLOB_ONLYDIR) ?: [], ...glob(__DIR__ . '/*-example/tests', \GLOB_ONLYDIR) ?: []]);
    $sharedKernel = ClassSet::fromDir(__DIR__ . '/packages/common/src', __DIR__ . '/packages/common/tests');
    $messaging = ClassSet::fromDir(__DIR__ . '/packages/messaging/src', __DIR__ . '/packages/messaging/tests');
    $personalData = ClassSet::fromDir(__DIR__ . '/packages/personal-data/src', __DIR__ . '/packages/personal-data/tests');
    $contracts = ClassSet::fromDir(...glob(__DIR__ . '/packages/*-contract/src', \GLOB_ONLYDIR) ?: []);
    $contract = $namespace('Contract');
    $testing = $namespace('Testing');
    $testHelpers = ClassSet::fromDir(__DIR__ . '/packages/testing/src');

    /** @var list<ArchRule> $libraryRules */
    $libraryRules = [];
    /** @var list<ArchRule> $testRules */
    $testRules = [];

    foreach ($modules as $module => $private) {
        $others = array_values(array_diff($moduleNamespaces, [$namespace($module)]));

        $libraryRules[] = Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces($namespace($module)))
            ->should(new NotDependsOnTheseNamespaces([...$others, $contract, $testing]))
            ->because('across deployments modules know each other only through HTTP and public events (ADR 0001, ADR 0003), and only tests read the schemas of their contracts (ADR 0013)');

        $testRules[] = Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces($namespace($module)))
            ->should(new NotDependsOnTheseNamespaces($others))
            ->because('tests know another module only through its contract package, never its classes (ADR 0013)');

        $libraryRules[] = Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces($namespace($module . 'App')))
            ->should(new NotDependsOnTheseNamespaces([...$others, $contract, $testing]))
            ->because('a runtime package wires its own module and Messaging only (ADR 0004)');

        $libraryRules[] = Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces($namespace($module . 'SymfonyBundle')))
            ->should(new NotDependsOnTheseNamespaces([...$others, ...array_map(static fn(string $other): string => $other . 'SymfonyBundle', $others), $contract, $testing]))
            ->because('a module\'s bundle wires its own module, Messaging and the shared bundles, never another module (ADR 0024)');

        $libraryRules[] = Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces($namespace($module . '\PublishedLanguage'), $namespace($module . '\ReadModel')))
            ->should(new NotDependsOnTheseNamespaces(array_map(static fn(string $part): string => $namespace($module . '\\' . $part), $private)))
            ->because('the published language and the read side never reach into private events or infrastructure');
    }

    $libraryRules[] = Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces(...array_map($namespace, $sharedBundles)))
        ->should(new NotDependsOnTheseNamespaces([...$moduleNamespaces, ...array_map(static fn(string $module): string => $namespace($module . 'SymfonyBundle'), array_keys($modules)), $contract, $testing]))
        ->because('a shared bundle is what every module needs in a kernel; it knows none of them (ADR 0024)');

    $adapterNamespaces = array_map($namespace, $providerAdapters);
    $libraryRules[] = Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces(...$adapterNamespaces))
        ->should(new NotDependsOnTheseNamespaces([...array_values(array_diff($moduleNamespaces, [$namespace('Access')])), $contract, $testing]))
        ->because('a provider adapter implements Access\'s provider directory and knows no other module (ADR 0017)');
    $libraryRules[] = Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces(...$moduleNamespaces))
        ->should(new NotDependsOnTheseNamespaces($adapterNamespaces))
        ->because('Access knows its provider directory as a port; an app picks the adapter by configuration (ADR 0017)');

    $messagingRule = Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces('ArchIM'))
        ->should(new NotDependsOnTheseNamespaces([...$moduleNamespaces, $contract, $testing]))
        ->because('Messaging is the infrastructure every module uses; it knows none of them');

    $personalDataRule = Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces('ArchIM'))
        ->should(new NotDependsOnTheseNamespaces([...$moduleNamespaces, $namespace('Messaging'), $contract, $testing]))
        ->because('the sealing of personal data (ADR 0011) is used by modules and knows none of them');

    $sharedKernelRule = Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces('ArchIM'))
        ->should(new NotDependsOnTheseNamespaces([...$moduleNamespaces, $namespace('Messaging'), $contract, $testing]))
        ->because('the shared kernel holds only generic types and knows no module');

    $libraryRules[] = Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces('ArchIM\*\Event'))
        ->andThat(new IsNotInterface())
        ->should(new HaveAttribute(NamedEvent::class))
        ->because('a stored event is known by its name, never by its class (public-events.md)');

    $libraryRules[] = Rule::allClasses()
        ->that(new HaveAttribute(NamedEvent::class))
        ->should(new ResideInOneOfTheseNamespaces('ArchIM\*\Event'))
        ->because('private events live in the module\'s Event namespace, outside its published language');

    $libraryRules[] = Rule::allClasses()
        ->that(new HaveAttribute(NamedEvent::class))
        ->should(new NotImplement(PublicEvent::class))
        ->because('a public event is never stored');

    $libraryRules[] = Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces('ArchIM\*\PublishedLanguage\PublicEvent'))
        ->should(new Implement(PublicEvent::class))
        ->because('a public event is published through the outbox as a PublicEvent');

    $libraryRules[] = Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces('ArchIM\*\PublishedLanguage\PublicEvent'))
        ->should(new NotHaveAttribute(NamedEvent::class))
        ->because('a public event is never stored');

    $libraryRules[] = Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces('ArchIM\*\PublishedLanguage', 'ArchIM\*\ReadModel'))
        ->andThat(new IsInterface())
        ->andThat(new HaveNameMatching('*Gateway'))
        ->should(new HaveAttribute(DbalTransaction::class))
        ->because('a gateway call does not go through the command bus, so without #[DbalTransaction] state and outbox rows are written in separate transactions');

    $config->add($library, ...$libraryRules);
    $config->add($tests, ...$testRules);
    $config->add($sharedKernel, $sharedKernelRule);
    $config->add($messaging, $messagingRule);
    $config->add($personalData, $personalDataRule);
    $config->add($testHelpers, Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces($testing))
        ->should(new NotDependsOnTheseNamespaces([...$moduleNamespaces, $namespace('Messaging'), $namespace('PersonalData'), $contract]))
        ->because('the test helpers serve every module, so they know none of them, only the shared kernel'));
    foreach (declaredPackageRules() as [$classes, $rule]) {
        $config->add($classes, $rule);
    }
    $config->add($contracts, Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces($contract))
        ->should(new DependsOnlyOnTheseNamespaces([]))
        ->because('a contract package holds only the schemas of a module\'s messages and where they are (ADR 0013)'));
    $config->add(ClassSet::fromDir(__DIR__ . '/demo-app/src', __DIR__ . '/demo-app/tests'), Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces($namespace('DemoApp')))
        ->should(new NotDependsOnTheseNamespaces(['ArchIM'], [$namespace('DemoApp')]))
        ->because('the demo knows the modules only through their public HTTP APIs, as any other client (ADR 0019)'));
};

/**
 * One rule for the code and one for the tests of every package: no archim/* package it does not declare.
 *
 * @return list<array{ClassSet, ArchRule}>
 */
function declaredPackageRules(): array
{
    $packages = [];
    // and of the examples of deployments (ADR 0028), which live in the repository's root
    foreach ([...glob(__DIR__ . '/packages/*/composer.json') ?: [], ...glob(__DIR__ . '/*-example/composer.json') ?: []] as $file) {
        $composer = json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
        $namespaces = [];
        foreach (array_keys($composer['autoload']['psr-4'] ?? []) as $prefix) {
            // the shared kernel owns the root namespace: its top-level classes and namespaces stand for it
            $namespaces = [...$namespaces, ...$prefix === 'ArchIM\\'
                ? array_map(static fn(string $path): string => 'ArchIM\\' . basename($path, '.php'), glob(\dirname($file) . '/src/*') ?: [])
                : [rtrim($prefix, '\\')]];
        }
        $packages[$composer['name']] = [
            'dir' => \dirname($file),
            'namespaces' => $namespaces,
            'require' => array_keys($composer['require'] ?? []),
            'require-dev' => array_keys($composer['require-dev'] ?? []),
        ];
    }

    $rules = [];
    foreach ($packages as $name => $package) {
        $undeclared = static fn(array $declared): array => array_merge(...array_values(array_map(
            static fn(array $other): array => $other['namespaces'],
            array_diff_key($packages, array_flip([$name, ...$declared])),
        )));
        foreach (['src' => $package['require'], 'tests' => [...$package['require'], ...$package['require-dev']]] as $dir => $declared) {
            if (!is_dir($package['dir'] . '/' . $dir)) {
                continue;
            }
            $rules[] = [
                ClassSet::fromDir($package['dir'] . '/' . $dir),
                Rule::allClasses()
                    ->that(new ResideInOneOfTheseNamespaces('ArchIM'))
                    ->should(new NotDependsOnTheseNamespaces($undeclared($declared)))
                    ->because(\sprintf('%s declares in composer.json every archim/* package %s (%s)', $name, $dir === 'src' ? 'its code uses' : 'its tests use', $dir === 'src' ? 'require' : 'require or require-dev')),
            ];
        }
    }

    return $rules;
}
