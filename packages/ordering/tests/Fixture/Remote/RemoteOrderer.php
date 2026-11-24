<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Fixture\Remote;

use ByDomain\ArchIM\Messaging\Reply\ReplyTo;
use Ecotone\Modelling\Attribute\Aggregate;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\Distributed;
use Ecotone\Modelling\Attribute\Identifier;

/** An orderer in another deployment: a case waiting for `OrderFinished` as JSON, addressed by `reply.target.caseId`. */
#[Aggregate]
final class RemoteOrderer
{
    public const string ORDER_FINISHED = 'remote.orderer.order_finished';

    /** @var list<array<string, mixed>> */
    private array $replies = [];

    public function __construct(#[Identifier] private string $caseId) {}

    /** @param array<string, mixed> $reply */
    #[Distributed]
    #[CommandHandler(self::ORDER_FINISHED, identifierMetadataMapping: ['caseId' => ReplyTo::TARGET_HEADER_PREFIX . 'caseId'])]
    public function orderFinished(array $reply): void
    {
        $this->replies[] = $reply;
    }

    /** @return list<array<string, mixed>> */
    public function replies(): array
    {
        return $this->replies;
    }
}
