<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Party;

use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Uid\Uuid;

/**
 * What the form of a new party asks, as Party's registration takes it (`PUT /party/v1/parties/{partyId}`): a person's
 * first and last name or an organization's name, by the kind chosen, the roles ticked and at most one registered
 * identifier. The demo checks nothing Party checks: Party answers what is wrong, and the form shows it.
 *
 * The party's id is chosen when the form is shown and goes with it, so that a form sent twice (a double click, a
 * browser sending it again) registers one party: Party answers the second registration under the same id as it is.
 */
final readonly class RegistrationForm
{
    /** The roles a party can be registered with; Party knows more, given or taken later. */
    public const array ROLES = ['client', 'active', 'head-office', 'subsidiary', 'test-company'];

    public const array IDENTIFIER_TYPES = ['PESEL', 'VAT', 'PASSPORT', 'TEXT'];

    /** @param list<string> $roles */
    public function __construct(
        public string $partyId,
        public string $kind = 'person',
        public string $firstName = '',
        public string $lastName = '',
        public string $name = '',
        public array $roles = [],
        public string $identifierType = '',
        public string $identifierValue = '',
    ) {}

    /** A form for a new party, under a new id. */
    public static function new(): self
    {
        return new self(Uuid::v4()->toRfc4122());
    }

    /** @param InputBag<bool|float|int|string|null> $form */
    public static function submitted(InputBag $form): self
    {
        $roles = $form->all('roles');

        return new self(
            partyId: $form->getString('partyId'),
            kind: $form->getString('kind') === 'organization' ? 'organization' : 'person',
            firstName: trim($form->getString('firstName')),
            lastName: trim($form->getString('lastName')),
            name: trim($form->getString('name')),
            roles: array_values(array_filter($roles, static fn(mixed $role): bool => \is_string($role) && $role !== '')),
            identifierType: $form->getString('identifierType'),
            identifierValue: trim($form->getString('identifierValue')),
        );
    }

    /** @return array<string, mixed> the body of the registration */
    public function registration(): array
    {
        $registration = $this->kind === 'organization'
            ? ['kind' => 'organization', 'name' => $this->name]
            : ['kind' => 'person', 'firstName' => $this->firstName, 'lastName' => $this->lastName];
        if ($this->roles !== []) {
            $registration['roles'] = $this->roles;
        }
        if ($this->identifierValue !== '') {
            $registration['registeredIdentifiers'] = [['type' => $this->identifierType, 'value' => $this->identifierValue]];
        }

        return $registration;
    }
}
