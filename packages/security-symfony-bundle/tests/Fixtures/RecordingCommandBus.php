<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\Fixtures;

use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\CommandBus;

/** The kernel's command bus, recorded: the commands sent by name. */
final class RecordingCommandBus implements CommandBus
{
    /** @var list<array{routingKey: string, command: mixed}> */
    public array $sent = [];

    public function send(object $command, array $metadata = []): mixed
    {
        throw new \LogicException('Not used by the security bundle');
    }

    public function sendWithRouting(string $routingKey, mixed $command = [], string $commandMediaType = MediaType::APPLICATION_X_PHP, array $metadata = []): mixed
    {
        $this->sent[] = ['routingKey' => $routingKey, 'command' => $command];

        return null;
    }
}
