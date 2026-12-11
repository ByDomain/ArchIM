<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\Fixtures;

use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\DistributedBus;

/** The kernel's Distributed Bus, recorded: the commands it sends, as they would travel. */
final class RecordingDistributedBus implements DistributedBus
{
    /** @var list<array{service: string, routingKey: string, payload: string, mediaType: string}> */
    public array $sentCommands = [];

    public function sendCommand(string $targetServiceName, string $routingKey, string $command, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        $this->sentCommands[] = ['service' => $targetServiceName, 'routingKey' => $routingKey, 'payload' => $command, 'mediaType' => $sourceMediaType];
    }

    public function convertAndSendCommand(string $targetServiceName, string $routingKey, object|array $command, array $metadata = []): void
    {
        throw new \LogicException('Not used by the security bundle');
    }

    public function publishEvent(string $routingKey, string $event, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        throw new \LogicException('Not used by the security bundle');
    }

    public function convertAndPublishEvent(string $routingKey, object|array $event, array $metadata = []): void
    {
        throw new \LogicException('Not used by the security bundle');
    }

    public function sendMessage(string $targetServiceName, string $targetChannelName, string $payload, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        throw new \LogicException('Not used by the security bundle');
    }
}
