<?php

declare(strict_types=1);

use ArchIM\OrderingSymfonyBundle\Behat\BehatKernel;
use ArchIM\OrderingSymfonyBundle\Behat\OrderingApiContext;
use Behat\Config\Config;
use Behat\Config\Extension;
use Behat\Config\Profile;
use Behat\Config\Suite;
use FriendsOfBehat\SymfonyExtension\ServiceContainer\SymfonyExtension;

// Ordering's HTTP API on a test kernel of the bundle. Run from the repository's root, always with --strict:
//     bin/behat -c packages/ordering-symfony-bundle/behat.dist.php --strict
return new Config()
    ->withProfile(
        new Profile('default')
            ->withExtension(new Extension(SymfonyExtension::class, ['kernel' => ['class' => BehatKernel::class, 'environment' => 'test', 'debug' => false]]))
            ->withSuite(new Suite('ordering')->withPaths(__DIR__ . '/features')->withContexts(OrderingApiContext::class)),
    );
