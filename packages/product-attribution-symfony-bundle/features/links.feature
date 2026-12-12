Feature: Linking parties to products
  A link says which party stands behind a product in a role (its manufacturer, brand owner, importer), from validFrom
  to validTo, both inclusive. It is added under a UUID the client chooses, once: the same link again is answered as it
  is, other data under its id is a conflict. It is allowed only for a product Product published and a party Party
  registered, as Product attribution knows them from their public events. It is ended, never lengthened.

  Background:
    Given Party registered the organization "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"
    And Product published the product type "pen-p100" from "2026-11-01T00:00:00+00:00"

  Scenario: A party is linked to a product under the client's id
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001" with body:
      """
      {
        "product": {"type": "TEXT", "value": "pen-p100"},
        "role": "manufacturer",
        "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10",
        "validFrom": "2026-11-01T00:00:00+00:00"
      }
      """
    Then the response status is 201
    And the response header "Location" is "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001"
    And the response body is:
      """
      {
        "linkId": "a1b2c3d4-0000-4000-8000-000000000001",
        "product": {"type": "TEXT", "value": "pen-p100"},
        "role": "manufacturer",
        "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10",
        "validFrom": "2026-11-01T00:00:00.000000+00:00",
        "validTo": null
      }
      """
    And Product attribution recorded 1 events for the link "a1b2c3d4-0000-4000-8000-000000000001"
    When I send a "GET" request to "/product-attribution/v1/links/A1B2C3D4-0000-4000-8000-000000000001"
    Then the response status is 200
    And the response field "linkId" is the text "a1b2c3d4-0000-4000-8000-000000000001"
    And the response field "role" is the text "manufacturer"

  Scenario: A link without a validity holds always, and moments with another offset are read in UTC
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000002" with body:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "brand-owner", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    Then the response status is 201
    And the response field "validFrom" is "null"
    And the response field "validTo" is "null"
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000003" with body:
      """
      {
        "product": {"type": "TEXT", "value": "pen-p100"},
        "role": "importer",
        "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10",
        "validFrom": "2026-12-01T01:00:00+01:00",
        "validTo": "2027-12-31T23:59:59.999999+01:00"
      }
      """
    Then the response status is 201
    And the response field "validFrom" is the text "2026-12-01T00:00:00.000000+00:00"
    And the response field "validTo" is the text "2027-12-31T22:59:59.999999+00:00"

  Scenario: The same link again is answered as it is, and changes nothing
    Given the link "a1b2c3d4-0000-4000-8000-000000000001" is added with:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validFrom": "2026-11-01T00:00:00+00:00"}
      """
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001" with body:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6F1C2A64-3B1D-4C55-9A0E-2A4F8B7C9D10", "validFrom": "2026-11-01T01:00:00+01:00"}
      """
    Then the response status is 200
    And the response field "validFrom" is the text "2026-11-01T00:00:00.000000+00:00"
    And Product attribution recorded 1 events for the link "a1b2c3d4-0000-4000-8000-000000000001"

  Scenario Outline: Other data under a link's id is a conflict: <change>
    Given Party registered the organization "0b6c1d2e-3f40-4a5b-8c6d-7e8f9a0b1c2d"
    And Product published the product type "pen-p200" from "2026-11-01T00:00:00+00:00"
    And the link "a1b2c3d4-0000-4000-8000-000000000001" is added with:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validFrom": "2026-11-01T00:00:00+00:00", "validTo": "2027-12-31T23:59:59.999999+00:00"}
      """
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001" with body:
      """
      <body>
      """
    Then the response is a 409 "conflict" problem saying "Link a1b2c3d4-0000-4000-8000-000000000001 is already added with other data"
    And Product attribution recorded 1 events for the link "a1b2c3d4-0000-4000-8000-000000000001"

    Examples:
      | change            | body                                                                                                                                                                                                       |
      | another product   | {"product": {"type": "TEXT", "value": "pen-p200"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validFrom": "2026-11-01T00:00:00+00:00", "validTo": "2027-12-31T23:59:59.999999+00:00"} |
      | another role      | {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "importer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validFrom": "2026-11-01T00:00:00+00:00", "validTo": "2027-12-31T23:59:59.999999+00:00"}     |
      | another party     | {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "0b6c1d2e-3f40-4a5b-8c6d-7e8f9a0b1c2d", "validFrom": "2026-11-01T00:00:00+00:00", "validTo": "2027-12-31T23:59:59.999999+00:00"} |
      | another start     | {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validFrom": "2026-11-02T00:00:00+00:00", "validTo": "2027-12-31T23:59:59.999999+00:00"} |
      | another end       | {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validFrom": "2026-11-01T00:00:00+00:00"}                                          |

  Scenario: A link ended since is a conflict when added again as it was
    Given the link "a1b2c3d4-0000-4000-8000-000000000001" is added with:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    And the link "a1b2c3d4-0000-4000-8000-000000000001" is ended at "2027-06-30T23:59:59.999999+00:00"
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001" with body:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    Then the response is a 409 "conflict" problem

  Scenario: A product with a UUID is linked by its UUID in lower case, whatever case it is sent in
    Given Product published the product type "9d3e5b7a-1c2f-4e6d-8a9b-0c1d2e3f4a5b" from "2026-11-01T00:00:00+00:00"
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000004" with body:
      """
      {"product": {"type": "UUID", "value": "9D3E5B7A-1C2F-4E6D-8A9B-0C1D2E3F4A5B"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    Then the response status is 201
    And the response field "product" is:
      """
      {"type": "UUID", "value": "9d3e5b7a-1c2f-4e6d-8a9b-0c1d2e3f4a5b"}
      """

  Scenario Outline: A link Product attribution's rules do not allow is refused: <rule>
    Given Product published the product type "pen-p300" from "2027-01-01T00:00:00+00:00"
    And the link "a1b2c3d4-0000-4000-8000-000000000001" is added with:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validFrom": "2026-11-01T00:00:00+00:00"}
      """
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000009" with body:
      """
      <body>
      """
    Then the response is a 422 "refused" problem saying "<detail>"
    And Product attribution recorded 0 events for the link "a1b2c3d4-0000-4000-8000-000000000009"

    Examples:
      | rule                                   | body                                                                                                                                                              | detail                                                                                                                                |
      | a product Product never published      | {"product": {"type": "TEXT", "value": "pen-p999"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}                                          | Product pen-p999 has no definition published during the link                                                                         |
      | a product not yet published then       | {"product": {"type": "TEXT", "value": "pen-p300"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validTo": "2026-12-31T23:59:59+00:00"} | Product pen-p300 has no definition published during the link                                                                         |
      | a party Party never registered         | {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "importer", "party": "0b6c1d2e-3f40-4a5b-8c6d-7e8f9a0b1c2d"}                                              | Party 0b6c1d2e-3f40-4a5b-8c6d-7e8f9a0b1c2d is not known (yet) from Party's public events                                             |
      | the same party in the same role again  | {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validFrom": "2027-01-01T00:00:00+00:00"} | Party 6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10 is already the manufacturer of pen-p100 for an overlapping period                         |

  Scenario Outline: A request that cannot be read is malformed: <case>
    When I send a "PUT" request to "/product-attribution/v1/links/<linkId>" with body:
      """
      <body>
      """
    Then the response is a 400 "malformed-request" problem saying "<detail>"

    Examples:
      | case                        | linkId                               | body                                                                                                                     | detail                                                                                                  |
      | a link id that is no UUID   | link-1                               | {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"} | A link id is a UUID, not link-1                                                                         |
      | a party that is no UUID     | a1b2c3d4-0000-4000-8000-000000000001 | {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "acme"}                                 | party is a UUID, not acme                                                                               |
      | a role in capitals          | a1b2c3d4-0000-4000-8000-000000000001 | {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "Manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"} | A role is a lower-case name with hyphens such as brand-owner, at most 64 characters, not Manufacturer |
      | another type of identifier  | a1b2c3d4-0000-4000-8000-000000000001 | {"product": {"type": "PART", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"} | Unknown type of a product identifier PART; it is one of TEXT, UUID                                      |
      | no role                     | a1b2c3d4-0000-4000-8000-000000000001 | {"product": {"type": "TEXT", "value": "pen-p100"}, "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}                        | role is required                                                                                        |
      | a moment that is none       | a1b2c3d4-0000-4000-8000-000000000001 | {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validFrom": "soon"} | validFrom must be a moment with its offset, for example 2026-12-01T10:00:00+00:00 |

  Scenario Outline: A value Product attribution does not accept is invalid: <case>
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001" with body:
      """
      <body>
      """
    Then the response is a 422 "invalid-value" problem

    Examples:
      | case                              | body                                                                                                                                                                  |
      | a UUID identifier holding no UUID | {"product": {"type": "UUID", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}                                               |
      | a validity ending before it starts | {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validFrom": "2027-01-01T00:00:00+00:00", "validTo": "2026-12-31T00:00:00+00:00"} |

  Scenario: A link is ended at a business date, and an end only shortens it
    Given the link "a1b2c3d4-0000-4000-8000-000000000001" is added with:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10", "validFrom": "2026-11-01T00:00:00+00:00"}
      """
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001/end" with body:
      """
      {"validTo": "2027-07-01T01:59:59.999999+02:00"}
      """
    Then the response status is 204
    When I send a "GET" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001"
    Then the response field "validTo" is the text "2027-06-30T23:59:59.999999+00:00"
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001/end" with body:
      """
      {"validTo": "2027-12-31T23:59:59.999999+00:00"}
      """
    Then the response status is 204
    And Product attribution recorded 2 events for the link "a1b2c3d4-0000-4000-8000-000000000001"
    When I send a "GET" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001"
    Then the response field "validTo" is the text "2027-06-30T23:59:59.999999+00:00"

  Scenario Outline: A link that does not exist is not found: <method> <path>
    When I send a "<method>" request to "<path>" with body:
      """
      {"validTo": "2027-06-30T23:59:59.999999+00:00"}
      """
    Then the response is a 404 "not-found" problem saying "<detail>"

    Examples:
      | method | path                                                                 | detail                                                    |
      | GET    | /product-attribution/v1/links/a1b2c3d4-0000-4000-8000-00000000000f     | Link a1b2c3d4-0000-4000-8000-00000000000f does not exist  |
      | GET    | /product-attribution/v1/links/link-1                                 | Link link-1 does not exist                                |
      | PUT    | /product-attribution/v1/links/a1b2c3d4-0000-4000-8000-00000000000f/end | Link a1b2c3d4-0000-4000-8000-00000000000f does not exist  |

  Scenario: An end without its date cannot be read
    Given the link "a1b2c3d4-0000-4000-8000-000000000001" is added with:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001/end" with body:
      """
      {}
      """
    Then the response is a 400 "malformed-request" problem saying "validTo is required"
