<?php

declare(strict_types=1);

namespace ArchIM\Testing;

use Ecotone\Enqueue\EnqueueMessageChannelBuilder;

/**
 * Ecotone's DBAL and AMQP channels wait up to ten seconds for a message (`EnqueueInboundChannelAdapterBuilder::
 * DEFAULT_RECEIVE_TIMEOUT`) before a consumer run with `ExecutionPollingMetadata::createWithFinishWhenNoMessages()`
 * finds an empty channel and ends. That suits a long-running consumer; a test drains channels whose messages are
 * already stored, so its every run on an empty channel would wait for nothing. Give a test bootstrap's extension
 * objects through `of()`: the channels among them wait `MILLISECONDS` instead, the rest is returned as it is.
 *
 * The channel of the Distributed Bus consumer (`distributed_<service>`) is declared by Ecotone itself, not by an
 * extension object, so it keeps Ecotone's ten seconds; `withExecutionTimeLimitInMilliseconds()` does not shorten that
 * wait either. Shortening it is a known gap, tracked as a follow-up (module-conventions, Tests).
 */
final class ShortReceiveTimeout
{
    /** Longer than the DBAL consumer's polling interval (200 ms), so that an empty channel is polled more than once. */
    public const int MILLISECONDS = 500;

    /**
     * @param list<object> $extensionObjects
     *
     * @return list<object>
     */
    public static function of(array $extensionObjects): array
    {
        foreach ($extensionObjects as $extensionObject) {
            if ($extensionObject instanceof EnqueueMessageChannelBuilder) {
                $extensionObject->withReceiveTimeout(self::MILLISECONDS);
            }
        }

        return $extensionObjects;
    }
}
