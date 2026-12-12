Feature: Relationships between products
  A relationship, "from TYPE to", is added under a UUID the client chooses, as Product's rules allow it, and holds from
  validFrom to validTo, both inclusive; null is open. It is never lengthened: it is ended at a business date.

  Background:
    Given the product type "pen-p100" is published from "2026-11-01T00:00:00+00:00"
    And the product type "refill-r7" is published from "2026-11-01T00:00:00+00:00"
    And the product type "clip-c3" is published from "2026-11-01T00:00:00+00:00"

  Scenario: A composition added under the client's id is read back as it was added
    When I send a "PUT" request to "/product/v1/relationships/5c2f7a1e-9b3d-4c8a-b6e5-1d2f3a4b5c6d" with body:
      """
      {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "refill-r7"},
       "quantity": {"amount": "2", "unit": {"symbol": "pcs", "name": "pieces"}}, "validFrom": "2026-12-01T01:00:00+01:00"}
      """
    Then the response status is 201
    And the response header "Location" is "/product/v1/relationships/5c2f7a1e-9b3d-4c8a-b6e5-1d2f3a4b5c6d"
    And the response body is:
      """
      {
        "relationshipId": "5c2f7a1e-9b3d-4c8a-b6e5-1d2f3a4b5c6d",
        "from": {"type": "TEXT", "value": "pen-p100"},
        "type": "CONSISTS_OF",
        "to": {"type": "TEXT", "value": "refill-r7"},
        "symmetric": false,
        "quantity": {"amount": "2", "unit": {"symbol": "pcs", "name": "pieces"}},
        "validFrom": "2026-12-01T00:00:00.000000+00:00",
        "validTo": null
      }
      """
    When I send a "GET" request to "/product/v1/relationships/5C2F7A1E-9B3D-4C8A-B6E5-1D2F3A4B5C6D"
    Then the response status is 200
    And the response field "relationshipId" is the text "5c2f7a1e-9b3d-4c8a-b6e5-1d2f3a4b5c6d"
    And the response field "validFrom" is the text "2026-12-01T00:00:00.000000+00:00"

  Scenario: The same relationship again is answered as it is; other data under its id is a conflict
    Given the relationship "8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f" is added with:
      """
      {"from": {"type": "TEXT", "value": "clip-c3"}, "type": "ACCESSORY_FOR", "to": {"type": "TEXT", "value": "pen-p100"}}
      """
    When I send a "PUT" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f" with body:
      """
      {"from": {"type": "TEXT", "value": "clip-c3"}, "type": "ACCESSORY_FOR", "to": {"type": "TEXT", "value": "pen-p100"}, "quantity": null}
      """
    Then the response status is 200
    And the response field "validTo" is "null"
    And Product recorded 1 events for the relationship "8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f"
    When I send a "PUT" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f" with body:
      """
      {"from": {"type": "TEXT", "value": "clip-c3"}, "type": "SPARE_PART_FOR", "to": {"type": "TEXT", "value": "pen-p100"}}
      """
    Then the response is a 409 "conflict" problem saying "Relationship 8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f is already added with other data"
    When I send a "PUT" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f" with body:
      """
      {"from": {"type": "TEXT", "value": "clip-c3"}, "type": "ACCESSORY_FOR", "to": {"type": "TEXT", "value": "pen-p100"}, "validFrom": "2026-12-01T00:00:00+00:00"}
      """
    Then the response is a 409 "conflict" problem
    When I send a "PUT" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f" with body:
      """
      {"from": {"type": "TEXT", "value": "clip-c3"}, "type": "ACCESSORY_FOR", "to": {"type": "TEXT", "value": "refill-r7"}}
      """
    Then the response is a 409 "conflict" problem
    When I send a "PUT" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f" with body:
      """
      {"from": {"type": "TEXT", "value": "clip-c3"}, "type": "ACCESSORY_FOR", "to": {"type": "TEXT", "value": "pen-p100"}, "validTo": "2027-12-31T23:59:59+00:00"}
      """
    Then the response is a 409 "conflict" problem
    When I send a "PUT" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f" with body:
      """
      {"from": {"type": "TEXT", "value": "refill-r7"}, "type": "ACCESSORY_FOR", "to": {"type": "TEXT", "value": "pen-p100"}}
      """
    Then the response is a 409 "conflict" problem
    And Product recorded 1 events for the relationship "8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f"

  Scenario: A composition with another quantity is another relationship
    Given the relationship "5c2f7a1e-9b3d-4c8a-b6e5-1d2f3a4b5c6d" is added with:
      """
      {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "refill-r7"},
       "quantity": {"amount": "2", "unit": {"symbol": "pcs", "name": "pieces"}}}
      """
    When I send a "PUT" request to "/product/v1/relationships/5c2f7a1e-9b3d-4c8a-b6e5-1d2f3a4b5c6d" with body:
      """
      {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "refill-r7"},
       "quantity": {"amount": "3", "unit": {"symbol": "pcs", "name": "pieces"}}}
      """
    Then the response is a 409 "conflict" problem
    When I send a "PUT" request to "/product/v1/relationships/5c2f7a1e-9b3d-4c8a-b6e5-1d2f3a4b5c6d" with body:
      """
      {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "refill-r7"},
       "quantity": {"amount": "2", "unit": {"symbol": "pcs", "name": "pieces"}}}
      """
    Then the response status is 200

  Scenario: A symmetric relationship is seen from either product
    Given the relationship "11111111-2222-4333-8444-555555555555" is added with:
      """
      {"from": {"type": "TEXT", "value": "refill-r7"}, "type": "COMPATIBLE_WITH", "to": {"type": "TEXT", "value": "clip-c3"}}
      """
    When I send a "GET" request to "/product/v1/definitions/clip-c3/related"
    Then the response status is 200
    And the response field "relationships" has 1 items
    And the response field "relationships.0.from" is:
      """
      {"type": "TEXT", "value": "clip-c3"}
      """
    And the response field "relationships.0.symmetric" is "true"
    When I send a "GET" request to "/product/v1/relationships/11111111-2222-4333-8444-555555555555"
    Then the response field "from.value" is the text "refill-r7"

  Scenario Outline: A relationship Product's rules do not allow is refused: <case>
    Given the relationship "aaaaaaaa-0000-4000-8000-000000000001" is added with:
      """
      {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "refill-r7"},
       "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}}
      """
    When I send a "PUT" request to "/product/v1/relationships/aaaaaaaa-0000-4000-8000-000000000002" with body:
      """
      <body>
      """
    Then the response is a 422 "refused" problem saying "<detail>"

    Examples:
      | case             | body                                                                                                                                                                       | detail                                                                         |
      | itself           | {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "COMPLEMENTED_BY", "to": {"type": "TEXT", "value": "pen-p100"}}                                                    | A product cannot be related to itself (pen-p100)                               |
      | never published  | {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "COMPLEMENTED_BY", "to": {"type": "TEXT", "value": "eraser-e1"}}                                                   | Product eraser-e1 has no definition published during the relationship          |
      | before published | {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "COMPLEMENTED_BY", "to": {"type": "TEXT", "value": "clip-c3"}, "validTo": "2026-10-31T23:59:59+00:00"}          | Product pen-p100 has no definition published during the relationship           |
      | a duplicate      | {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "refill-r7"}, "quantity": {"amount": "3", "unit": {"symbol": "pcs", "name": "pieces"}}} | pen-p100 CONSISTS_OF refill-r7 is already defined for an overlapping period |
      | a cycle          | {"from": {"type": "TEXT", "value": "refill-r7"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "pen-p100"}, "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}} | refill-r7 CONSISTS_OF pen-p100 would close a cycle                          |

  Scenario Outline: A relationship with a value Product does not take is invalid: <case>
    When I send a "PUT" request to "/product/v1/relationships/aaaaaaaa-0000-4000-8000-000000000003" with body:
      """
      <body>
      """
    Then the response is a 422 "invalid-value" problem saying "<detail>"

    Examples:
      | case                         | body                                                                                                                                                                         | detail                                                 |
      | a composition without amount | {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "refill-r7"}}                                                         | CONSISTS_OF needs the quantity of the component        |
      | a composition of nothing     | {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "refill-r7"}, "quantity": {"amount": "0", "unit": {"symbol": "pcs", "name": "pieces"}}} | The quantity of a component must be positive |
      | a quantity of an accessory   | {"from": {"type": "TEXT", "value": "clip-c3"}, "type": "ACCESSORY_FOR", "to": {"type": "TEXT", "value": "pen-p100"}, "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}} | ACCESSORY_FOR has no quantity                |
      | an end before its start      | {"from": {"type": "TEXT", "value": "clip-c3"}, "type": "ACCESSORY_FOR", "to": {"type": "TEXT", "value": "pen-p100"}, "validFrom": "2027-01-02T00:00:00+00:00", "validTo": "2027-01-01T00:00:00+00:00"} | Validity.validTo must be greater than or equal to validFrom |

  Scenario Outline: A request that cannot be read is malformed: <case>
    When I send a "PUT" request to "/product/v1/relationships/<id>" with body:
      """
      <body>
      """
    Then the response is a 400 "malformed-request" problem saying "<detail>"

    Examples:
      | case               | id                                   | body                                                                                                                                       | detail                                                                                                                                                   |
      | an id of no UUID   | pen-and-refill                       | {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "COMPLEMENTED_BY", "to": {"type": "TEXT", "value": "clip-c3"}}                     | A relationship id is a UUID, not pen-and-refill                                                                                                          |
      | an unknown type    | aaaaaaaa-0000-4000-8000-000000000004 | {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "PART_OF", "to": {"type": "TEXT", "value": "clip-c3"}}                             | Unknown type of a relationship PART_OF; it is one of UPGRADABLE_TO, SUBSTITUTED_BY, REPLACED_BY, COMPLEMENTED_BY, COMPATIBLE_WITH, INCOMPATIBLE_WITH, CONSISTS_OF, SPARE_PART_FOR, ACCESSORY_FOR |
      | no from            | aaaaaaaa-0000-4000-8000-000000000004 | {"type": "COMPLEMENTED_BY", "to": {"type": "TEXT", "value": "clip-c3"}}                                                                    | from is required                                                                                                                                         |
      | an unknown id type | aaaaaaaa-0000-4000-8000-000000000004 | {"from": {"type": "EAN", "value": "pen-p100"}, "type": "COMPLEMENTED_BY", "to": {"type": "TEXT", "value": "clip-c3"}}                      | Unknown type of a product identifier EAN; it is one of TEXT, UUID                                                                                        |
      | a number of pieces | aaaaaaaa-0000-4000-8000-000000000004 | {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "refill-r7"}, "quantity": {"amount": 2, "unit": {"symbol": "pcs", "name": "pieces"}}} | quantity.amount must be a string                                                                      |
      | an amount with an exponent | aaaaaaaa-0000-4000-8000-000000000004 | {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "refill-r7"}, "quantity": {"amount": "1e3", "unit": {"symbol": "pcs", "name": "pieces"}}} | quantity.amount must be a decimal number such as 2.5, not 1e3 |
      | an amount without a whole part | aaaaaaaa-0000-4000-8000-000000000004 | {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "refill-r7"}, "quantity": {"amount": ".5", "unit": {"symbol": "pcs", "name": "pieces"}}} | quantity.amount must be a decimal number such as 2.5, not .5 |
      | an amount with a space | aaaaaaaa-0000-4000-8000-000000000004 | {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "refill-r7"}, "quantity": {"amount": " 1", "unit": {"symbol": "pcs", "name": "pieces"}}} | quantity.amount must be a decimal number such as 2.5, not  1 |
      | a moment without offset | aaaaaaaa-0000-4000-8000-000000000004 | {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "COMPLEMENTED_BY", "to": {"type": "TEXT", "value": "clip-c3"}, "validFrom": "2027-01-01T00:00:00"} | validFrom must be a moment with its offset, for example 2026-12-01T10:00:00+00:00                                                   |

  Scenario: A validity sent with another offset is converted to UTC, and the same moment again is the same relationship
    When I send a "PUT" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f" with body:
      """
      {"from": {"type": "TEXT", "value": "clip-c3"}, "type": "ACCESSORY_FOR", "to": {"type": "TEXT", "value": "pen-p100"},
       "validFrom": "2027-01-01T02:00:00+02:00", "validTo": "2027-12-31T23:59:59-05:00"}
      """
    Then the response status is 201
    And the response field "validFrom" is the text "2027-01-01T00:00:00.000000+00:00"
    And the response field "validTo" is the text "2028-01-01T04:59:59.000000+00:00"
    When I send a "PUT" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f" with body:
      """
      {"from": {"type": "TEXT", "value": "clip-c3"}, "type": "ACCESSORY_FOR", "to": {"type": "TEXT", "value": "pen-p100"},
       "validFrom": "2027-01-01T00:00:00+00:00", "validTo": "2028-01-01T04:59:59+00:00"}
      """
    Then the response status is 200
    When I send a "PUT" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f/end" with body:
      """
      {"validTo": "2027-07-01T01:59:59+02:00"}
      """
    Then the response status is 204
    When I send a "GET" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f"
    Then the response field "validTo" is the text "2027-06-30T23:59:59.000000+00:00"

  Scenario: A relationship is ended at a business date, and never lengthened
    Given the relationship "8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f" is added with:
      """
      {"from": {"type": "TEXT", "value": "clip-c3"}, "type": "ACCESSORY_FOR", "to": {"type": "TEXT", "value": "pen-p100"}}
      """
    When I send a "PUT" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f/end" with body:
      """
      {"validTo": "2027-06-30T23:59:59+00:00"}
      """
    Then the response status is 204
    When I send a "GET" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f"
    Then the response field "validTo" is the text "2027-06-30T23:59:59.000000+00:00"
    When I send a "PUT" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f/end" with body:
      """
      {"validTo": "2027-06-30T23:59:59+00:00"}
      """
    Then the response status is 204
    When I send a "PUT" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f/end" with body:
      """
      {"validTo": "2027-12-31T23:59:59+00:00"}
      """
    Then the response status is 204
    And Product recorded 2 events for the relationship "8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f"
    When I send a "GET" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f"
    Then the response field "validTo" is the text "2027-06-30T23:59:59.000000+00:00"
    When I send a "PUT" request to "/product/v1/relationships/8e1d2c3b-4a5f-4e6d-9c7b-0a1b2c3d4e5f/end" with body:
      """
      {}
      """
    Then the response is a 400 "malformed-request" problem saying "validTo is required"

  Scenario Outline: A relationship never added is not found: <method> <path>
    When I send a "<method>" request to "<path>" with body:
      """
      {"validTo": "2027-06-30T23:59:59+00:00"}
      """
    Then the response is a 404 "not-found" problem saying "<detail>"

    Examples:
      | method | path                                                           | detail                                                        |
      | GET    | /product/v1/relationships/aaaaaaaa-0000-4000-8000-00000000000f     | Relationship aaaaaaaa-0000-4000-8000-00000000000f does not exist |
      | GET    | /product/v1/relationships/pen-and-refill                           | Relationship pen-and-refill does not exist                       |
      | PUT    | /product/v1/relationships/aaaaaaaa-0000-4000-8000-00000000000f/end | Relationship aaaaaaaa-0000-4000-8000-00000000000f does not exist |
