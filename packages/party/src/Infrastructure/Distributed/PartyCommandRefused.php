<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Distributed;

/**
 * A command from another deployment Party will not carry out, decided before anything is written; its message is the
 * reason sent to the `replyTo`.
 */
final class PartyCommandRefused extends \DomainException {}
