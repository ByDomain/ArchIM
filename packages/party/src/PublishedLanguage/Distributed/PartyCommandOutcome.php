<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Distributed;

use Assert\Assertion;

/**
 * What Party answers to the `replyTo` of a command from another deployment (ADR 0012), JSON with the schema
 * `party.command_outcome.json`: the command and party it is about, the outcome (`registered`, `role_added` or
 * `refused` with the reason) and the sender's `context`, returned unchanged (left out when empty). A repeated command gets the outcome of the
 * first one.
 */
final readonly class PartyCommandOutcome implements \JsonSerializable
{
    public const string REGISTERED = 'registered';
    public const string ROLE_ADDED = 'role_added';
    public const string REFUSED = 'refused';

    /** @param array<string, string> $context */
    public function __construct(
        public string $command,
        public string $partyId,
        public string $outcome,
        public ?string $reason = null,
        public array $context = [],
    ) {
        Assertion::inArray($outcome, [self::REGISTERED, self::ROLE_ADDED, self::REFUSED]);
        Assertion::same($outcome === self::REFUSED, $reason !== null, 'A refusal, and only a refusal, has a reason');
    }

    public static function refused(string $command, string $partyId, string $reason, array $context): self
    {
        return new self($command, $partyId, self::REFUSED, $reason, $context);
    }

    /** @return array{command: string, partyId: string, outcome: string, reason: ?string, context?: array<string, string>} the context left out when empty */
    public function jsonSerialize(): array
    {
        $outcome = ['command' => $this->command, 'partyId' => $this->partyId, 'outcome' => $this->outcome, 'reason' => $this->reason];

        return $this->context === [] ? $outcome : [...$outcome, 'context' => $this->context];
    }
}
