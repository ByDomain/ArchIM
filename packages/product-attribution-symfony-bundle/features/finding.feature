Feature: Finding who stands behind what
  The parties behind a product, the products of a party and the parties behind every component of an assembly, at a
  moment (now unless given), in a role when one is asked about. A link stays when Product withdraws its product; the
  components of an assembly follow the compositions Product publishes.

  Background:
    Given Party registered the organization "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"
    And Party registered the organization "0b6c1d2e-3f40-4a5b-8c6d-7e8f9a0b1c2d"
    And Product published the product type "pen-p100" from "2026-11-01T00:00:00+00:00"
    And Product published the product type "refill-r7" from "2026-11-01T00:00:00+00:00"
    And Product published the product type "ball-b1" from "2026-11-01T00:00:00+00:00"
    And the link "a1b2c3d4-0000-4000-8000-000000000001" is added with:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validFrom": "2026-11-01T00:00:00+00:00", "validTo": "2026-12-31T23:59:59.999999+00:00"}
      """
    And the link "a1b2c3d4-0000-4000-8000-000000000002" is added with:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "0b6c1d2e-3f40-4a5b-8c6d-7e8f9a0b1c2d", "validFrom": "2027-01-01T00:00:00+00:00"}
      """
    And the link "a1b2c3d4-0000-4000-8000-000000000003" is added with:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "brand-owner", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """

  Scenario: The parties behind a product now are those whose links hold now, by role, then party
    When I send a "GET" request to "/product-attribution/v1/products/pen-p100/parties"
    Then the response status is 200
    And the response body is:
      """
      {"links": [
        {"linkId": "a1b2c3d4-0000-4000-8000-000000000003", "product": {"type": "TEXT", "value": "pen-p100"}, "role": "brand-owner", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validFrom": null, "validTo": null},
        {"linkId": "a1b2c3d4-0000-4000-8000-000000000001", "product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validFrom": "2026-11-01T00:00:00.000000+00:00", "validTo": "2026-12-31T23:59:59.999999+00:00"}
      ]}
      """

  Scenario: The parties behind a product at another moment, in one role
    When I send a "GET" request to "/product-attribution/v1/products/pen-p100/parties?role=manufacturer&validAt=2027-01-01T01:00:00%2B01:00"
    Then the response status is 200
    And the response field "links" has 1 items
    And the response field "links.0.party" is the text "0b6c1d2e-3f40-4a5b-8c6d-7e8f9a0b1c2d"
    When I send a "GET" request to "/product-attribution/v1/products/pen-p100/parties?role=manufacturer&validAt=2027-01-01T00:59:59%2B01:00"
    Then the response field "links.0.party" is the text "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"

  Scenario: An ended link no longer holds after its end
    Given the link "a1b2c3d4-0000-4000-8000-000000000003" is ended at "2026-11-30T23:59:59.999999+00:00"
    When I send a "GET" request to "/product-attribution/v1/products/pen-p100/parties?role=brand-owner"
    Then the response body is:
      """
      {"links": []}
      """

  Scenario: A product Product withdrew keeps the parties behind it
    Given Product withdrew the product type "pen-p100" from "2026-12-01T00:00:00+00:00"
    When I send a "GET" request to "/product-attribution/v1/products/pen-p100/parties?role=brand-owner"
    Then the response field "links" has 1 items

  Scenario: A product with a UUID is named in a path by its UUID, whatever case it is written in
    Given Product published the product type "9d3e5b7a-1c2f-4e6d-8a9b-0c1d2e3f4a5b" from "2026-11-01T00:00:00+00:00"
    And the link "a1b2c3d4-0000-4000-8000-000000000007" is added with:
      """
      {"product": {"type": "UUID", "value": "9d3e5b7a-1c2f-4e6d-8a9b-0c1d2e3f4a5b"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    When I send a "GET" request to "/product-attribution/v1/products/9D3E5B7A-1C2F-4E6D-8A9B-0C1D2E3F4A5B/parties"
    Then the response field "links" has 1 items
    And the response field "links.0.linkId" is the text "a1b2c3d4-0000-4000-8000-000000000007"

  Scenario: A product without links has no parties
    When I send a "GET" request to "/product-attribution/v1/products/pen-p999/parties"
    Then the response status is 200
    And the response body is:
      """
      {"links": []}
      """

  Scenario: The products a party stands behind, by role, then product
    Given the link "a1b2c3d4-0000-4000-8000-000000000004" is added with:
      """
      {"product": {"type": "TEXT", "value": "refill-r7"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    When I send a "GET" request to "/product-attribution/v1/parties/6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10/products"
    Then the response status is 200
    And the response field "links" has 3 items
    And the response field "links.0.role" is the text "brand-owner"
    And the response field "links.1.product" is:
      """
      {"type": "TEXT", "value": "pen-p100"}
      """
    And the response field "links.2.product" is:
      """
      {"type": "TEXT", "value": "refill-r7"}
      """
    When I send a "GET" request to "/product-attribution/v1/parties/6F1C2A64-3B1D-4C55-9A0E-2A4F8B7C9D10/products?role=manufacturer&validAt=2027-01-01T00:00:00%2B00:00"
    Then the response field "links" has 1 items
    And the response field "links.0.linkId" is the text "a1b2c3d4-0000-4000-8000-000000000004"

  Scenario: The parties behind every component of an assembly, down to the last level
    Given Product composed "pen-p100" of "refill-r7" from "2026-11-01T00:00:00+00:00"
    And Product composed "refill-r7" of "ball-b1" from "2026-12-15T00:00:00+00:00"
    And the link "a1b2c3d4-0000-4000-8000-000000000004" is added with:
      """
      {"product": {"type": "TEXT", "value": "refill-r7"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    And the link "a1b2c3d4-0000-4000-8000-000000000005" is added with:
      """
      {"product": {"type": "TEXT", "value": "ball-b1"}, "role": "manufacturer", "party": "0b6c1d2e-3f40-4a5b-8c6d-7e8f9a0b1c2d"}
      """
    And the link "a1b2c3d4-0000-4000-8000-000000000006" is added with:
      """
      {"product": {"type": "TEXT", "value": "ball-b1"}, "role": "importer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    When I send a "GET" request to "/product-attribution/v1/products/pen-p100/components/parties?validAt=2026-12-15T00:00:00%2B00:00"
    Then the response status is 200
    And the response body is:
      """
      {"components": [
        {"component": {"type": "TEXT", "value": "refill-r7"}, "assembly": {"type": "TEXT", "value": "pen-p100"}, "level": 1, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"},
        {"component": {"type": "TEXT", "value": "ball-b1"}, "assembly": {"type": "TEXT", "value": "refill-r7"}, "level": 2, "role": "importer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"},
        {"component": {"type": "TEXT", "value": "ball-b1"}, "assembly": {"type": "TEXT", "value": "refill-r7"}, "level": 2, "role": "manufacturer", "party": "0b6c1d2e-3f40-4a5b-8c6d-7e8f9a0b1c2d"}
      ]}
      """
    When I send a "GET" request to "/product-attribution/v1/products/pen-p100/components/parties?role=manufacturer"
    Then the response field "components" has 1 items
    And the response field "components.0.component" is:
      """
      {"type": "TEXT", "value": "refill-r7"}
      """

  Scenario Outline: A query that cannot be read is malformed: <case>
    When I send a "GET" request to "<path>"
    Then the response is a 400 "malformed-request" problem saying "<detail>"

    Examples:
      | case                     | path                                                                                          | detail                                                                                              |
      | a role in capitals       | /product-attribution/v1/products/pen-p100/parties?role=Brand                                  | A role is a lower-case name with hyphens such as brand-owner, at most 64 characters, not Brand     |
      | a moment that is none    | /product-attribution/v1/products/pen-p100/components/parties?validAt=today                    | validAt must be a moment with its offset, for example 2026-12-01T10:00:00+00:00                     |
      | a role given twice       | /product-attribution/v1/parties/6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10/products?role[]=importer | role must be a single value                                                                         |

  Scenario: A path naming no party finds none
    When I send a "GET" request to "/product-attribution/v1/parties/acme/products"
    Then the response is a 404 "not-found" problem saying "Party acme is not known"
