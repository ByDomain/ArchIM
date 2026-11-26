<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Package;

use Assert\Assertion;

/**
 * PackageStructure defines what products can be in a package and how they can be combined.
 */
final readonly class PackageStructure
{
    /** @var array<string, ProductSet> */
    private array $productSets;

    /** @var SelectionRule[] */
    private array $selectionRules;

    /**
     * @param ProductSet[]    $productSets keyed by their names, whatever keys they are given with
     * @param SelectionRule[] $selectionRules
     */
    public function __construct(array $productSets, array $selectionRules)
    {
        Assertion::notEmpty($productSets, 'ProductSets must not be empty');
        Assertion::allIsInstanceOf($productSets, ProductSet::class, 'Product sets must be a list of ProductSets');
        Assertion::notEmpty($selectionRules, 'Selection rules');
        Assertion::allIsInstanceOf($selectionRules, SelectionRule::class, 'Selection rules must be a list of SelectionRules');

        $byName = [];
        foreach ($productSets as $productSet) {
            $byName[$productSet->name()] = $productSet;
        }
        Assertion::count($byName, \count($productSets), 'Product set names must be unique');
        $this->productSets = $byName;
        $this->selectionRules = $selectionRules;
    }

    public function __toString(): string
    {
        return sprintf('PackageStructure{sets=%d, rules=%d}', count($this->productSets), count($this->selectionRules));
    }

    /** @return array<string, ProductSet> */
    public function productSets(): array
    {
        return $this->productSets;
    }

    /** @return SelectionRule[] */
    public function selectionRules(): array
    {
        return $this->selectionRules;
    }

    /** @param SelectedProduct[] $selection */
    public function validate(array $selection): PackageValidationResult
    {
        Assertion::allIsInstanceOf($selection, SelectedProduct::class, 'Selection must be a list of SelectedProducts');

        $errors = [];
        foreach ($this->selectionRules as $i => $rule) {
            if (!$rule->isSatisfiedBy($selection)) {
                $errors[] = sprintf('Rule %d not satisfied: %s', $i + 1, $rule);
            }
        }

        return empty($errors) ? PackageValidationResult::success() : PackageValidationResult::failure($errors);
    }
}
