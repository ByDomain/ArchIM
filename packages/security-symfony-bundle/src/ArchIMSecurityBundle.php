<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle;

use ArchIM\Messaging\ModuleAddresses;
use ArchIM\RuntimeSymfonyBundle\ArchIMRuntimeBundle;
use ArchIM\SecuritySymfonyBundle\Catalogue\PermissionCatalogue;
use ArchIM\SecuritySymfonyBundle\Catalogue\PublishCataloguesCommand;
use ArchIM\SecuritySymfonyBundle\Ecotone\AccessEvents;
use ArchIM\SecuritySymfonyBundle\Ecotone\CatalogueSender;
use ArchIM\SecuritySymfonyBundle\Ecotone\SecurityContext;
use ArchIM\SecuritySymfonyBundle\Http\ApiFirewall;
use ArchIM\SecuritySymfonyBundle\User\Users;
use ArchIM\SecuritySymfonyBundle\Voter\PermissionVoter;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Ecotone\Modelling\CommandBus;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * What authorises a module's API in a Symfony kernel, once per kernel whatever modules it runs (ADR 0007, ADR 0017,
 * ADR 0024): the kernel's projection of Access's public events (`AccessEvents`, on `security.access_events`, with its
 * migration), the user provider reading it (`Users`), the voter deciding the modules' permissions
 * (`PermissionVoter`), the firewall's answers as `application/problem+json` (`ApiFirewall`), and the step of every
 * deploy putting the modules' permission catalogues in the kernel's outbox for Access
 * (`archim:security:publish-catalogues`, forwarded by `ecotone:run security.catalogues`). It knows no
 * module: a module's bundle provides its catalogue (`PermissionCatalogue`) and guards its controllers with
 * `#[IsGranted]`; the application configures the firewall:
 *
 * ```yaml
 * security:
 *     providers:
 *         archim: { id: ArchIM\SecuritySymfonyBundle\User\Users }
 *     firewalls:
 *         api:
 *             pattern: ^/party/v1/
 *             stateless: true
 *             provider: archim
 *             entry_point: ArchIM\SecuritySymfonyBundle\Http\ApiFirewall
 *             access_denied_handler: ArchIM\SecuritySymfonyBundle\Http\ApiFirewall
 *             access_token:
 *                 token_handler: { oidc: { … } }
 *                 failure_handler: ArchIM\SecuritySymfonyBundle\Http\ApiFirewall
 *     access_decision_manager: { strategy: unanimous }
 *     access_control:
 *         - { path: ^/party/v1/, roles: IS_AUTHENTICATED }
 * ```
 */
final class ArchIMSecurityBundle extends AbstractBundle
{
    protected string $extensionAlias = 'archim_security';

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('archim_runtime')) {
            throw new \LogicException(\sprintf('%s projects Access\'s events with the kernel\'s Ecotone: enable %s in the kernel', self::class, ArchIMRuntimeBundle::class));
        }
        $builder->prependExtensionConfig('ecotone', ['namespaces' => ['ArchIM\SecuritySymfonyBundle\Ecotone']]);
        if ($builder->hasExtension('doctrine_migrations')) {
            $builder->prependExtensionConfig('doctrine_migrations', ['migrations_paths' => ['ArchIM\SecuritySymfonyBundle\Migrations' => __DIR__ . '/Migrations']]);
        }
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->registerForAutoconfiguration(PermissionCatalogue::class)->addTag(PermissionCatalogue::TAG);

        $services = $container->services();
        $connection = new Reference(ArchIMRuntimeBundle::CONNECTION);
        $services->set(SecurityContext::class);
        $services->set(AccessEvents::class)->args([$connection]);
        $services->set(Users::class)->args([$connection]);
        $services->set(PermissionVoter::class)->tag('security.voter');
        $services->set(ApiFirewall::class)->args([new Reference('security.token_storage')]);
        $services->set(CatalogueSender::class)->args([new Reference(ModuleAddresses::class)]);
        $services->set(PublishCataloguesCommand::class)
            ->args([
                new TaggedIteratorArgument(PermissionCatalogue::TAG),
                new Reference(CommandBus::class),
                new Reference(EcotoneClockInterface::class),
            ])
            ->tag('console.command');
    }
}
