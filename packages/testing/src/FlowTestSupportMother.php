<?php

declare(strict_types=1);

namespace ArchIM\Testing;

use ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ArchIM\Infrastructure\Converter\ValidityConverter;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;

/**
 * Ecotone Lite for a module's tests: the shared kernel's converters and infrastructure, in memory unless a test asks
 * for the database or asynchronous endpoints.
 */
final class FlowTestSupportMother
{
    /** In-memory by default: no broker, no database, no event store; DB-backed tests enable them with withDatabase(). */
    private const array ASYNC_MODULES = [
        ModulePackageList::ASYNCHRONOUS_PACKAGE,
        ModulePackageList::AMQP_PACKAGE,
        ModulePackageList::DBAL_PACKAGE,
        ModulePackageList::EVENT_SOURCING_PACKAGE,
    ];

    private array $classesToResolve = [];
    private array $container = [];
    private array $extensions = [];
    private bool $addInMemoryStateStoredRepository = false;
    private bool $addInMemoryEventSourcedRepository = false;

    private function __construct(
        private readonly array $converters,
        private array $namespaces,
        private array $skippedModules,
        private array $interceptors,
    ) {}

    public static function createBuilder(): self
    {
        return new self(
            converters: self::converters(),
            // only the shared kernel's infrastructure; each package adds its own namespace,
            // so a test never boots another package's handlers or converters
            namespaces: [
                'ArchIM\Infrastructure',
            ],
            skippedModules: self::ASYNC_MODULES,
            interceptors: [],
        );
    }

    public function build(): FlowTestSupport
    {
        $interceptorClasses = array_map(static fn(object $interceptor): string => $interceptor::class, $this->interceptors);

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: array_merge(
                $interceptorClasses,
                $this->classesToResolve,
            ),
            containerOrAvailableServices: array_merge(
                $this->interceptors,
                $this->container,
                $this->converters,
            ),
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withNamespaces($this->namespaces)
                ->withSkippedModulePackageNames($this->skippedModules)
                ->withExtensionObjects($this->extensions),
            addInMemoryStateStoredRepository: $this->addInMemoryStateStoredRepository,
            addInMemoryEventSourcedRepository: $this->addInMemoryEventSourcedRepository,
        );
    }

    public function withInMemoryEventSourcedRepository(): self
    {
        $this->addInMemoryEventSourcedRepository = true;

        return $this;
    }

    public function withClassesToResolve(array $classesToResolve): self
    {
        $this->classesToResolve = $classesToResolve;

        return $this;
    }

    public function withContainer(array $container): self
    {
        $this->container = $container;

        return $this;
    }

    public function withExtensions(array $extensions): self
    {
        $this->extensions = $extensions;

        return $this;
    }

    public function withAddedNamespaces(array $namespaces): self
    {
        $this->namespaces = array_merge($this->namespaces, $namespaces);

        return $this;
    }

    public function withInterceptor(object $interceptor): self
    {
        $this->interceptors = array_filter(
            $this->interceptors,
            static fn($existingInterceptor) => !$existingInterceptor instanceof $interceptor,
        );

        $this->interceptors[] = $interceptor;

        return $this;
    }

    public function withDatabase(): self
    {
        $this->skippedModules = array_values(array_diff($this->skippedModules, [ModulePackageList::DBAL_PACKAGE, ModulePackageList::EVENT_SOURCING_PACKAGE]));

        return $this;
    }

    public function enableAsynchronousEndpoints(): self
    {
        $this->skippedModules = [];

        return $this;
    }

    public function disableAsynchronous(): self
    {
        $this->skippedModules = self::ASYNC_MODULES;

        return $this;
    }

    private static function converters(): array
    {
        return [new ValidityConverter(), new JsonArrayConverter()];
    }
}
