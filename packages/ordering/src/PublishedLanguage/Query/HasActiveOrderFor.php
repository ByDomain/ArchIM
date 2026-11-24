<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Query;

use Assert\Assertion;

/** Is there an active order of one of the processes with a line whose specification has the attribute set to the value? */
final readonly class HasActiveOrderFor
{
    /** @param string[] $processIds checked to be a list */
    public function __construct(
        public array $processIds,
        public string $attribute,
        public string $value,
    ) {
        Assertion::true(array_is_list($processIds), 'Process ids must be a list');
        Assertion::allString($processIds, 'Process ids must be strings');
        Assertion::notBlank(trim($attribute), 'Line attribute must not be empty');
    }
}
