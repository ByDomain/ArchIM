<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PartyLink\Policy;

use Assert\Assertion;
use ByDomain\ArchIM\Product\PartyLink\ProductPartyLinkGraph;
use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\PartyLink\ProposedProductPartyLink;

/** A customer rule: only the roles of the customer's vocabulary, for example manufacturer, brand owner and importer. */
final readonly class RoleVocabulary implements ProductPartyLinkDefiningPolicy
{
    /** @var list<string> */
    private array $roles;

    public function __construct(ProductPartyRole ...$roles)
    {
        Assertion::notEmpty($roles, 'A role vocabulary needs at least one role');
        $this->roles = array_values(array_map(static fn(ProductPartyRole $role): string => $role->name, $roles));
    }

    public function violationOf(ProposedProductPartyLink $proposed, ProductPartyLinkGraph $graph): ?string
    {
        if (\in_array($proposed->role->name, $this->roles, true)) {
            return null;
        }

        return \sprintf('Role %s is not in the vocabulary (%s)', $proposed->role, implode(', ', $this->roles));
    }
}
