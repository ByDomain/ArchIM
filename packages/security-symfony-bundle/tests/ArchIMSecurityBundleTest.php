<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

final class ArchIMSecurityBundleTest extends TestCase
{
    #[Test]
    public function it_needs_the_runtime_of_the_kernel(): void
    {
        $builder = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir()]));
        $extension = new ArchIMSecurityBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $builder->registerExtension($extension);

        $this->expectExceptionMessage('enable ArchIM\RuntimeSymfonyBundle\ArchIMRuntimeBundle in the kernel');

        $extension->prepend($builder);
    }
}
