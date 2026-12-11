<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\Catalogue;

use ArchIM\SecuritySymfonyBundle\Ecotone\CatalogueSender;
use ArchIM\SecuritySymfonyBundle\Ecotone\SecurityContext;
use Assert\Assertion;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Ecotone\Modelling\CommandBus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A step of every deploy of a kernel running modules (ADR 0017): the catalogue of each of its modules, published at the
 * moment of the deploy, stored in the kernel's outbox of catalogues, from which `CatalogueSender` forwards it to Access
 * (`access.replace_permission_catalogue`) whenever Access can be reached, so that Access holds the permissions roles
 * can hold. Access orders catalogues by that moment, so sending one again changes nothing.
 */
#[AsCommand('archim:security:publish-catalogues', 'Send the permission catalogues of the kernel\'s modules to Access')]
final class PublishCataloguesCommand extends Command
{
    /** @param iterable<PermissionCatalogue> $catalogues */
    public function __construct(
        private readonly iterable $catalogues,
        private readonly CommandBus $commandBus,
        private readonly EcotoneClockInterface $clock,
    ) {
        parent::__construct();
    }

    /** @return array{module: string, publishedAt: string, permissions: list<array{permission: string, description: string, defaultRoles: list<string>, resourceKinds: list<string>}>} */
    public static function command(PermissionCatalogue $catalogue, \DateTimeImmutable $publishedAt): array
    {
        Assertion::regex($catalogue->module(), '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/D', \sprintf('A module is named by a word in lower case: %s', $catalogue->module()));
        Assertion::maxLength($catalogue->module(), 64, \sprintf('A module is named in at most 64 characters: %s', $catalogue->module()));
        $permissions = $catalogue->permissions();
        foreach ($permissions as $permission) {
            Assertion::same($permission->module(), $catalogue->module(), \sprintf('Permission %s is not of module %s', $permission->permission, $catalogue->module()));
        }

        return [
            'module' => $catalogue->module(),
            'publishedAt' => $publishedAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.uP'),
            'permissions' => array_map(static fn(CataloguedPermission $permission): array => [
                'permission' => $permission->permission,
                'description' => $permission->description,
                'defaultRoles' => $permission->defaultRoles,
                'resourceKinds' => $permission->resourceKinds,
            ], $permissions),
        ];
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        foreach ($this->catalogues as $catalogue) {
            $this->commandBus->sendWithRouting(CatalogueSender::SEND, self::command($catalogue, $now));
            $output->writeln(\sprintf('The catalogue of %s is in the outbox, forwarded to Access by ecotone:run %s.', $catalogue->module(), SecurityContext::CATALOGUES));
        }

        return Command::SUCCESS;
    }
}
