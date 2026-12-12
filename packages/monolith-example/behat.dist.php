<?php

declare(strict_types=1);

use ArchIM\MonolithExample\MonolithContext;
use ArchIM\MonolithExample\MonolithKernel;
use Behat\Config\Config;
use Behat\Config\Extension;
use Behat\Config\Profile;
use Behat\Config\Suite;
use FriendsOfBehat\SymfonyExtension\ServiceContainer\SymfonyExtension;

// ArchIM deployed as a monolith: the modules' bundles in one kernel, on PostgreSQL and RabbitMQ. Run from the
// repository's root, always with --strict:
//     bin/behat -c packages/monolith-example/behat.dist.php --strict
return new Config()
    ->withProfile(
        new Profile('default')
            ->withExtension(new Extension(SymfonyExtension::class, ['kernel' => ['class' => MonolithKernel::class, 'environment' => 'test', 'debug' => false]]))
            ->withSuite(new Suite('monolith')->withPaths(__DIR__ . '/features')->withContexts(MonolithContext::class)),
    );
