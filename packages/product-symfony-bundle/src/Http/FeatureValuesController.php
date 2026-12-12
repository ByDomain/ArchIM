<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Http;

use ArchIM\Product\ProductType;
use ArchIM\Product\PublishedLanguage\FeatureValueIssue;
use ArchIM\Product\PublishedLanguage\FeatureValuesValidator;
use ArchIM\Product\ReadModel\FindVersionValidAt;
use ArchIM\Product\ReadModel\ProductQueriesGateway;
use ArchIM\ProductSymfonyBundle\Security\ProductPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Values of a product type's features checked against the version valid at a moment, as Product's
 * `FeatureValuesValidator` checks them: a value its feature's constraint does not take is an issue; a feature without
 * a value and a name the definition has no feature of are left out.
 */
final readonly class FeatureValuesController
{
    public function __construct(
        private ProductQueriesGateway $queries,
        private Definitions $definitions,
        private FeatureValuesValidator $validator,
    ) {}

    /**
     * `POST /product/v1/definitions/{productId}/feature-values/validation`: `values` by feature name, checked against
     * the version valid at `validAt` (now unless given); answers the issues and the values in their canonical form.
     */
    #[IsGranted(ProductPermissions::VIEW)]
    public function validate(string $productId, Request $request): JsonResponse
    {
        $id = Definitions::identifier($productId);
        $body = JsonBody::of($request);
        $values = $body->object('values')->entries();
        $at = $body->optionalMoment('validAt') ?? $this->definitions->now();
        $version = $this->queries->versionValidAt(new FindVersionValidAt($id, $at))
            ?? throw new NotFoundHttpException(\sprintf('No version of definition %s is valid at %s', $id, HttpApi::moment($at)));
        if (!$version->definition instanceof ProductType) {
            throw new \DomainException(\sprintf('Definition %s is a package type; only a product type has features', $id));
        }

        $validated = $this->validator->validate($version->definition->featureTypes(), $values);
        $canonical = [];
        foreach ($validated->attributes as $feature => $value) {
            // a value of many is canonical as a JSON list in a string; the API answers the list itself
            $canonical[$feature] = \is_array($values[$feature]) ? json_decode($value, true, flags: \JSON_THROW_ON_ERROR) : $value;
        }

        return new JsonResponse([
            'productId' => (string) $id,
            'versionNumber' => $version->versionNumber,
            'valid' => !$validated->hasIssues(),
            'issues' => array_map(static fn(FeatureValueIssue $issue): array => ['feature' => $issue->field, 'value' => $issue->invalidValue, 'expected' => $issue->expected], $validated->issues),
            'values' => (object) $canonical,
        ]);
    }
}
