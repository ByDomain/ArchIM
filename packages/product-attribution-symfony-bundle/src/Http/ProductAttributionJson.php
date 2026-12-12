<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle\Http;

use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\ProductAttribution\ReadModel\ComponentPartyRecord;
use ArchIM\ProductAttribution\ReadModel\ProductPartyLinkRecord;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Ramsey\Uuid\Uuid;

/**
 * Links between products and parties as Product attribution's HTTP API reads and answers them: a product as Product
 * publishes its identifier (`{"type": "TEXT", "value": "pen-p100"}`), a party by its id, a role from the module's
 * vocabulary.
 */
final class ProductAttributionJson
{
    /** @return array<string, mixed> a link as it was added, with its validity now (both ends inclusive, null is open) */
    public static function link(ProductPartyLinkRecord $link): array
    {
        return [
            'linkId' => (string) $link->linkId,
            'product' => $link->product->toArray(),
            'role' => $link->role->name,
            'party' => (string) $link->party,
            'validFrom' => HttpApi::optionalMoment($link->validFrom),
            'validTo' => HttpApi::optionalMoment($link->validTo),
        ];
    }

    /**
     * @param list<ProductPartyLinkRecord> $links
     *
     * @return array{links: list<array<string, mixed>>}
     */
    public static function links(array $links): array
    {
        return ['links' => array_map(self::link(...), $links)];
    }

    /**
     * @param list<ComponentPartyRecord> $components
     *
     * @return array{components: list<array<string, mixed>>}
     */
    public static function components(array $components): array
    {
        return ['components' => array_map(static fn(ComponentPartyRecord $component): array => [
            'component' => $component->component->toArray(),
            'assembly' => $component->assembly->toArray(),
            'level' => $component->level,
            'role' => $component->role->name,
            'party' => (string) $component->party,
        ], $components)];
    }

    /**
     * A product identifier sent as Product publishes it. Its type is one of Product's; whether a UUID is one is for the
     * module to decide.
     */
    public static function product(JsonBody $identifier): ProductId
    {
        $type = $identifier->string('type');
        if (!\in_array($type, [ProductId::TEXT, ProductId::UUID], true)) {
            throw new MalformedRequest(\sprintf('Unknown type of a product identifier %s; it is one of %s, %s', $type, ProductId::TEXT, ProductId::UUID));
        }

        return ProductId::of($type, $identifier->string('value'));
    }

    /** A role of the module's vocabulary is a lower-case name with hyphens; anything else cannot be read. */
    public static function role(string $name): ProductPartyRole
    {
        try {
            return ProductPartyRole::of($name);
        } catch (\InvalidArgumentException $malformed) {
            throw new MalformedRequest(\sprintf('A role is a lower-case name with hyphens such as brand-owner, at most 64 characters, not %s', $name), $malformed);
        }
    }

    public static function party(string $partyId, string $key): PartyId
    {
        if (!Uuid::isValid($partyId)) {
            throw new MalformedRequest(\sprintf('%s is a UUID, not %s', $key, $partyId));
        }

        return PartyId::ofString($partyId);
    }

    /** The role a query asks about, any when it gives none. */
    public static function optionalRole(JsonBody $query): ?ProductPartyRole
    {
        $role = $query->optionalString('role');

        return $role === null ? null : self::role($role);
    }
}
