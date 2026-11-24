<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Assert\Assertion;

/**
 * The role a party plays in an order or in one of its lines. A value, not a closed list: the general roles of the
 * Ordering archetype are constants here, roles of a specific process (for example DEBTOR of invoice issuance,
 * RECEIVER_TO of an e-mail notification) belong to the module that defines the process, together with its
 * `RoleValidationPolicy`.
 */
final readonly class RoleInOrder implements \Stringable
{
    public const string ORDERER = 'ORDERER';
    public const string PAYER = 'PAYER';
    public const string RECEIVER = 'RECEIVER';
    public const string SENDER = 'SENDER';
    public const string SELLER = 'SELLER';
    public const string EXECUTOR = 'EXECUTOR';
    public const string DELIVERY_CONTACT = 'DELIVERY_CONTACT';
    public const string PICKUP_AUTHORIZED = 'PICKUP_AUTHORIZED';

    public function __construct(public string $name)
    {
        Assertion::regex($name, '/^[A-Z][A-Z0-9]*(_[A-Z0-9]+)*$/', \sprintf('Role in order must be an upper-case name such as ORDERER or RECEIVER_TO, got "%s"', $name));
    }

    public static function of(string $name): self
    {
        return new self($name);
    }

    public function __toString(): string
    {
        return $this->name;
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }
}
