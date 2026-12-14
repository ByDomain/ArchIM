<?php

declare(strict_types=1);

return [
    Symfony\Bundle\FrameworkBundle\FrameworkBundle::class => ['all' => true],
    Doctrine\Bundle\DoctrineBundle\DoctrineBundle::class => ['all' => true],
    Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle::class => ['all' => true],
    Ecotone\SymfonyBundle\EcotoneSymfonyBundle::class => ['all' => true],
    Symfony\Bundle\SecurityBundle\SecurityBundle::class => ['all' => true],
    ArchIM\RuntimeSymfonyBundle\ArchIMRuntimeBundle::class => ['all' => true],
    ArchIM\SecuritySymfonyBundle\ArchIMSecurityBundle::class => ['all' => true],
    ArchIM\ProductAttributionSymfonyBundle\ArchIMProductAttributionBundle::class => ['all' => true],
];
