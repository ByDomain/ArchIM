<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Fixtures;

use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\DistributedBus;

/** The Distributed Bus of a Product deployment, recorded: what the outbox forwarder publishes, as it would travel. */
final class RecordingDistributedBus implements DistributedBus
{
    /** @var list<array{routingKey: string, payload: string, metadata: array<string, mixed>}> */
    public array $published = [];

    public function publishEvent(string $routingKey, string $event, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        $this->published[] = ['routingKey' => $routingKey, 'payload' => $event, 'metadata' => $metadata];
    }

    public function sendCommand(string $targetServiceName, string $routingKey, string $command, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        throw new \LogicException('Product sends no commands');
    }

    public function convertAndSendCommand(string $targetServiceName, string $routingKey, object|array $command, array $metadata = []): void
    {
        throw new \LogicException('Product sends no commands');
    }

    public function convertAndPublishEvent(string $routingKey, object|array $event, array $metadata = []): void
    {
        throw new \LogicException('Not used by the outbox');
    }

    public function sendMessage(string $targetServiceName, string $targetChannelName, string $payload, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        throw new \LogicException('Product sends no messages');
    }
}
