<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Fixture;

use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\DistributedBus;

final class RecordingDistributedBus implements DistributedBus
{
    /** @var list<array{service: string, routingKey: string, payload: array<string, mixed>, metadata: array<string, mixed>}> */
    public array $sentCommands = [];

    public function sendCommand(string $targetServiceName, string $routingKey, string $command, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        $this->sentCommands[] = ['service' => $targetServiceName, 'routingKey' => $routingKey, 'payload' => json_decode($command, true, flags: \JSON_THROW_ON_ERROR), 'metadata' => $metadata];
    }

    public function convertAndSendCommand(string $targetServiceName, string $routingKey, object|array $command, array $metadata = []): void
    {
        throw new \LogicException('Not used');
    }

    public function publishEvent(string $routingKey, string $event, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        throw new \LogicException('Not used');
    }

    public function convertAndPublishEvent(string $routingKey, object|array $event, array $metadata = []): void
    {
        throw new \LogicException('Not used');
    }

    public function sendMessage(string $targetServiceName, string $targetChannelName, string $payload, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        throw new \LogicException('Not used');
    }
}
